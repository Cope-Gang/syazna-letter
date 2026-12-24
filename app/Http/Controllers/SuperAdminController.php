<?php

namespace App\Http\Controllers;

use App\Support\LetterEntityCodeResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        return view('letter.syazna.super-admin');
    }

    public function dashboard(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'type' => ['nullable', 'in:internal,customer'],
        ]);
        $core = DB::connection('core');
        $letter = DB::connection('letter');
        $now = now();
        $activityWindow = $now->copy()->subDays(29)->startOfDay();
        $activeOrganizationIds = $core->table('organizations')
            ->where('status', 'active')
            ->pluck('id');
        $organizationQuery = $core->table('organizations')
            ->select(['id', 'name', 'status', 'is_internal'])
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('organizations.name', 'like', '%'.$search.'%')
                        ->orWhereExists(function ($subsidiaries) use ($search): void {
                            $subsidiaries->selectRaw('1')
                                ->from('sub_organizations')
                                ->whereColumn('sub_organizations.organization_id', 'organizations.id')
                                ->where('sub_organizations.name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when(
                $filters['type'] ?? null,
                fn ($query, string $type) => $query->where('is_internal', $type === 'internal'),
            )
            ->orderBy('name')
            ->orderBy('id');
        $organizations = $organizationQuery->paginate(5)->withQueryString();
        $organizationIds = $organizations->getCollection()->pluck('id');
        $subsidiariesByOrganization = $core->table('sub_organizations')
            ->select(['id', 'organization_id', 'name', 'status'])
            ->whereIn('organization_id', $organizationIds)
            ->orderBy('name')
            ->get()
            ->groupBy('organization_id');
        $memberCountsByOrganization = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->whereIn('memberships.organization_id', $organizationIds)
            ->select('memberships.organization_id')
            ->selectRaw('COUNT(*) as active_members')
            ->groupBy('memberships.organization_id')
            ->get()
            ->keyBy('organization_id');
        $memberCountsBySubsidiary = $core->table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.status', 'active')
            ->where('users.status', 'active')
            ->whereNotNull('memberships.sub_organization_id')
            ->whereIn('memberships.organization_id', $organizationIds)
            ->select('memberships.sub_organization_id')
            ->selectRaw('COUNT(*) as active_members')
            ->groupBy('memberships.sub_organization_id')
            ->get()
            ->keyBy('sub_organization_id');
        $templateCountsByOrganization = $letter->table('letter_templates')
            ->whereIn('organization_id', $organizationIds)
            ->select('organization_id')
            ->selectRaw('COUNT(*) as total_templates')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as published_templates', ['published'])
            ->groupBy('organization_id')
            ->get()
            ->keyBy('organization_id');
        $templateCountsBySubsidiary = $letter->table('letter_templates')
            ->whereNotNull('sub_organization_id')
            ->whereIn('organization_id', $organizationIds)
            ->select(['organization_id', 'sub_organization_id'])
            ->selectRaw('COUNT(*) as total_templates')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as published_templates', ['published'])
            ->groupBy('organization_id', 'sub_organization_id')
            ->get()
            ->keyBy('sub_organization_id');
        $letterCountsByOrganization = $letter->table('generated_letters')
            ->where('generated_at', '>=', $activityWindow)
            ->whereIn('organization_id', $organizationIds)
            ->select('organization_id')
            ->selectRaw('COUNT(*) as recent_letters')
            ->groupBy('organization_id')
            ->get()
            ->keyBy('organization_id');
        $letterCountsBySubsidiary = $letter->table('generated_letters')
            ->where('generated_at', '>=', $activityWindow)
            ->whereNotNull('sub_organization_id')
            ->whereIn('organization_id', $organizationIds)
            ->select(['organization_id', 'sub_organization_id'])
            ->selectRaw('COUNT(*) as recent_letters')
            ->groupBy('organization_id', 'sub_organization_id')
            ->get()
            ->keyBy('sub_organization_id');
        $organizationMaintenance = $letter->table('letter_system_settings')
            ->where('setting_key', 'maintenance_mode')
            ->where('setting_value', '1')
            ->whereIn('organization_id', $organizationIds)
            ->pluck('organization_id')
            ->flip();
        $publishedOrganizationIds = $letter->table('letter_templates')
            ->where('status', 'published')
            ->distinct()
            ->pluck('organization_id');
        $activityCounts = $letter->table('generated_letters')
            ->selectRaw('DATE(generated_at) as activity_date, COUNT(*) as total')
            ->whereBetween('generated_at', [$now->copy()->subDays(6)->startOfDay(), $now])
            ->groupBy('activity_date')
            ->pluck('total', 'activity_date');
        $letterActivity = collect(range(6, 0))
            ->map(function (int $daysAgo) use ($activityCounts, $now): array {
                $date = $now->copy()->subDays($daysAgo)->startOfDay();
                $dateKey = $date->toDateString();

                return [
                    'date' => $date->translatedFormat('M j'),
                    'label' => $date->translatedFormat('D'),
                    'count' => (int) ($activityCounts[$dateKey] ?? 0),
                ];
            })
            ->all();

        foreach ($organizations as $organization) {
            $organizationMembers = $memberCountsByOrganization->get($organization->id);
            $organizationTemplates = $templateCountsByOrganization->get($organization->id);
            $organizationLetters = $letterCountsByOrganization->get($organization->id);
            $organization->active_members = (int) ($organizationMembers->active_members ?? 0);
            $organization->total_templates = (int) ($organizationTemplates->total_templates ?? 0);
            $organization->published_templates = (int) ($organizationTemplates->published_templates ?? 0);
            $organization->recent_letters = (int) ($organizationLetters->recent_letters ?? 0);
            $organization->maintenance_enabled = $organizationMaintenance->has($organization->id);
            $organization->subsidiaries = $subsidiariesByOrganization
                ->get($organization->id, collect())
                ->map(function (object $subsidiary) use (
                    $memberCountsBySubsidiary,
                    $templateCountsBySubsidiary,
                    $letterCountsBySubsidiary,
                ): object {
                    $members = $memberCountsBySubsidiary->get($subsidiary->id);
                    $templates = $templateCountsBySubsidiary->get($subsidiary->id);
                    $letters = $letterCountsBySubsidiary->get($subsidiary->id);
                    $subsidiary->active_members = (int) ($members->active_members ?? 0);
                    $subsidiary->total_templates = (int) ($templates->total_templates ?? 0);
                    $subsidiary->published_templates = (int) ($templates->published_templates ?? 0);
                    $subsidiary->recent_letters = (int) ($letters->recent_letters ?? 0);

                    return $subsidiary;
                })
                ->values();
        }

        return view('letter.syazna.dashboard', [
            'statistics' => [
                'organizations' => $core->table('organizations')->count(),
                'activeOrganizations' => $activeOrganizationIds->count(),
                'organizationsWithoutPublishedTemplates' => $activeOrganizationIds
                    ->diff($publishedOrganizationIds)
                    ->count(),
                'subOrganizations' => $core->table('sub_organizations')->count(),
                'userAccounts' => $core->table('users')->count(),
                'activeAccounts' => $core->table('users')->where('status', 'active')->count(),
                'superAdmins' => $core->table('users')->where('is_super_admin', true)->count(),
                'templates' => $letter->table('letter_templates')->count(),
                'draftTemplates' => $letter->table('letter_templates')->where('status', 'draft')->count(),
                'publishedTemplates' => $letter->table('letter_templates')->where('status', 'published')->count(),
                'generatedLetters' => $letter->table('generated_letters')->count(),
                'generatedLettersLast30Days' => $letter->table('generated_letters')
                    ->whereBetween('generated_at', [$activityWindow, $now])
                    ->count(),
                'organizationsInMaintenance' => $letter->table('letter_system_settings')
                    ->where('setting_key', 'maintenance_mode')
                    ->where('setting_value', '1')
                    ->whereIn('organization_id', $activeOrganizationIds)
                    ->count(),
            ],
            'letterActivity' => $letterActivity,
            'organizations' => $organizations,
            'filters' => $filters,
            'hasOrganizationFilters' => collect($filters)->contains(
                static fn ($value): bool => $value !== null && $value !== '',
            ),
        ]);
    }

    public function backfillReferenceCodes(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);
        $result = app(LetterEntityCodeResolver::class)->backfillMissingCodes();

        return redirect()->route('syazna.super-admin.index')->with('status', __(
            'Reference code backfill complete: :assigned new codes assigned; :skipped existing codes left unchanged.',
            [
                'assigned' => $result['assigned'],
                'skipped' => $result['skipped'],
            ],
        ));
    }

    private function ensureSuperAdmin(Request $request): void
    {
        $identity = $request->attributes->get('letter.identity');
        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            \is_array($identity)
                && ($identity['user']['id'] ?? null) === $userId
                && ($identity['user']['is_super_admin'] ?? false) === true,
            403,
        );
    }
}
