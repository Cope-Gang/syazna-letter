<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Support\CoreMembershipLetterPersonCode;
use App\Support\LetterEntityCodeResolver;
use App\Support\LetterPersonCodeGenerator;
use App\Support\LetterTemplateContent;
use App\Support\LetterTypeCatalog;
use App\Support\SystemMaintenanceMode;
use App\Support\TemplateContentUploadStore;
use App\Support\TemplateDocxRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareLetterDatabase();
        $this->prepareCoreDatabase();
    }

    public function test_the_letter_login_screen_accepts_local_credentials(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Syazna Letter')
            ->assertSee('Sign in with your Syazna email and password')
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertDontSee('Continue with Syazna SSO');
    }

    public function test_guest_access_retains_the_selected_organization_and_redirects_to_login(): void
    {
        $organizationId = $this->createOrganization();

        $this->get('/?organization_id='.$organizationId)
            ->assertRedirectToRoute('login')
            ->assertSessionHas('letter.requested_organization_id', $organizationId);
    }

    public function test_language_selection_translates_and_persists_across_dashboard_requests(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post('/locale/switch', ['locale' => 'ms'])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertSee('Papan pemuka')
            ->assertSee('Bahasa')
            ->assertSee('Sediakan dan urus surat organisasi anda dalam ruang kerja bersama dengan akses yang konsisten.');

        $this->post('/locale/switch', ['locale' => 'fr'])
            ->assertSessionHasErrors(['locale' => 'Pilihan bahasa tidak sah.']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Papan pemuka');
    }

    public function test_help_page_shows_access_steps_and_common_workspace_links(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/help')
            ->assertOk()
            ->assertSee('Try these steps first')
            ->assertSee('Check the selected organization')
            ->assertSee('Review your account details')
            ->assertSee('Ask your Syazna administrator')
            ->assertSee('Common tasks')
            ->assertSee(route('account'))
            ->assertSee(route('letter-requests.index'));
    }

    public function test_an_active_core_user_can_sign_in_with_local_credentials(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'password' => Hash::make('correct-password'),
        ]);
        $organizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);

        $this->get('/')
            ->assertOk()
            ->assertSee('Welcome, '.$user->name)
            ->assertSee('Templates')
            ->assertSee('Sign out')
            ->assertSee('id="dashboard-sidebar"', false)
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('sidebar-collapse-toggle', false)
            ->assertSee('topbar-sidebar-toggle', false)
            ->assertSee('aria-label="Hide sidebar"', false)
            ->assertSee('mobile-bottom-nav', false)
            ->assertSee('href="'.route('templates.index').'"', false)
            ->assertSee('href="'.route('letter-requests.index').'" aria-label="Create a letter"', false)
            ->assertSee('href="'.route('account').'"', false)
            ->assertSee('MAIN')
            ->assertSee('SYAZNA')
            ->assertDontSee('href="#templates"', false)
            ->assertSessionHas('letter.organization_id', $organizationId);
    }

    public function test_internal_members_can_access_all_navigation_pages(): void
    {
        $employee = User::factory()->create(['status' => 'active']);
        $employeeOrganizationId = $this->createOrganization();
        $this->giveMembership($employee, $employeeOrganizationId);

        $this->actingAs($employee)
            ->withSession(['letter.organization_id' => $employeeOrganizationId])
            ->get('/')
            ->assertOk()
            ->assertSee('MAIN')
            ->assertSee('SYAZNA')
            ->assertSee('ADMINISTRATION')
            ->assertDontSee('APPROVAL')
            ->assertDontSee('Approval inbox')
            ->assertSee('Create a letter');

        $this->get('/administration/members')->assertOk();
        $this->get('/approvals')->assertNotFound();

        $manager = User::factory()->create(['status' => 'active']);
        $managerOrganizationId = $this->createOrganization();
        $this->giveMembership($manager, $managerOrganizationId, role: 'manager');

        $this->actingAs($manager)
            ->withSession(['letter.organization_id' => $managerOrganizationId])
            ->get('/')
            ->assertOk()
            ->assertDontSee('APPROVAL')
            ->assertDontSee('Approval inbox')
            ->assertSee('ADMINISTRATION');

        $this->get('/approvals')->assertNotFound();
        $this->get('/administration/members')->assertOk();
    }

    public function test_internal_members_can_generate_and_download_letters_for_organization_recipients(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        $recipient = User::factory()->create(['name' => 'Lee & Sons', 'status' => 'active']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        $webpArtwork = 'data:image/webp;base64,'.base64_encode($this->tinyWebpBytes());
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'header_html' => '<img src="'.$webpArtwork.'" alt="Header artwork" data-template-artwork="header">',
                'body_html' => '<div style="font-family:Times New Roman;font-size:14pt;line-height:21.7pt"><p>Dear {{recipient_name}}, your letter is ready.</p></div>',
                'footer_html' => '<img src="'.$webpArtwork.'" alt="Footer artwork" data-template-artwork="footer">',
            ]);

        $this->actingAs($requester)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('letter-requests.index', [
                'category' => 'recruitment-onboarding',
                'letter_type_id' => 'offer',
            ]))
            ->assertOk()
            ->assertSee('Test letter')
            ->assertSee('Offer')
            ->assertSee('Create letter');
        $this->get(route('letter-requests.create', $templateId))
            ->assertOk()
            ->assertSee('data-live-letter-preview', false)
            ->assertSee('data-letter-preview-locale="'.app()->getLocale().'"', false)
            ->assertSee('data-letter-preview-source="header"', false)
            ->assertSee('data-letter-preview-source="body"', false)
            ->assertSee('data-letter-preview-source="footer"', false)
            ->assertSee('data-template-artwork="header"', false)
            ->assertSee('data-template-artwork="footer"', false)
            ->assertSee('data-letter-preview-page-template', false)
            ->assertSee('data-letter-preview-pages', false)
            ->assertSee('Letter preview')
            ->assertSee('Dear {{recipient_name}}, your letter is ready.', false)
            ->assertSee('<select', false)
            ->assertSee('name="field_values[recipient_name]"', false)
            ->assertSee('value="'.$recipientMembershipId.'"', false)
            ->assertSee('Lee &amp; Sons', false)
            ->assertSee((string) $recipient->getAttribute('email'))
            ->assertSee('Generate letter (PDF)')
            ->assertSee('Ready to generate');

        $this->from(route('letter-requests.create', $templateId))
            ->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $versionId,
                'sub_organization_id' => 'organization',
                'field_values' => ['recipient_name' => ''],
            ])
            ->assertRedirect(route('letter-requests.create', $templateId))
            ->assertSessionHasErrors('field_values.recipient_name');
        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());

        $response = $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => ['recipient_name' => $recipientMembershipId],
        ]);
        $generatedLetter = DB::connection('letter')->table('generated_letters')->first();

        $this->assertNotNull($generatedLetter);
        $response->assertRedirect(route('generated-letters.download', $generatedLetter->id));
        $this->assertNull($generatedLetter->request_id);
        $this->assertSame($requester->getAuthIdentifier(), $generatedLetter->created_by_user_id);
        $this->assertSame($recipientMembershipId, $generatedLetter->recipient_membership_id);
        $this->assertSame('Lee & Sons', $generatedLetter->recipient_name_snapshot);
        $this->assertSame(
            ['recipient_name' => 'Lee & Sons'],
            json_decode($generatedLetter->field_values, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertSame('pdf', $generatedLetter->output_format);
        $this->assertNotNull($generatedLetter->document_sha256);
        $generationAudit = AuditLog::query()
            ->where('action', 'generated_letter.created')
            ->first();
        $this->assertNotNull($generationAudit);
        $this->assertSame([
            'template_title' => 'Test letter',
            'template_id' => $templateId,
            'template_version_id' => $versionId,
            'version_no' => 1,
            'recipient_membership_id' => $recipientMembershipId,
            'recipient_name' => 'Lee & Sons',
            'output_format' => 'pdf',
        ], $generationAudit->changes);
        Storage::disk('letter-private')->assertExists($generatedLetter->rendered_document_path);
        $pdf = Storage::disk('letter-private')->get($generatedLetter->rendered_document_path);
        $this->assertStringStartsWith('%PDF', $pdf);
        preg_match_all('/\/BaseFont\s*\/([A-Za-z0-9-]+)/', $pdf, $pdfFonts);
        $this->assertContains('Times-Roman', $pdfFonts[1]);
        $this->assertGreaterThanOrEqual(1, substr_count($pdf, '/Subtype /Image'));

        $this->get(route('generated-letters.download', $generatedLetter->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $otherMember = User::factory()->create(['status' => 'active']);
        $this->giveMembership($otherMember, $organizationId);
        $this->actingAs($otherMember)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('generated-letters.download', $generatedLetter->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_internal_members_can_generate_letters_without_a_recipient(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'fields' => json_encode([
                    ['key' => 'announcement', 'label' => 'Announcement', 'type' => 'text', 'required' => true],
                ], JSON_THROW_ON_ERROR),
                'body_html' => '<p>{{announcement}}</p>',
            ]);

        $this->actingAs($requester)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('letter-requests.create', $templateId))
            ->assertOk()
            ->assertSee('name="field_values[announcement]"', false)
            ->assertDontSee('name="field_values[recipient_name]"', false);

        $response = $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => ['announcement' => 'Office closed on Friday'],
        ]);
        $generatedLetter = DB::connection('letter')->table('generated_letters')->first();

        $this->assertNotNull($generatedLetter);
        $response->assertRedirect(route('generated-letters.download', $generatedLetter->id));
        $this->assertNull($generatedLetter->recipient_membership_id);
        $this->assertNull($generatedLetter->recipient_name_snapshot);
        $this->assertSame(
            ['announcement' => 'Office closed on Friday'],
            json_decode($generatedLetter->field_values, true, 512, JSON_THROW_ON_ERROR),
        );
        $generationAudit = AuditLog::query()
            ->where('action', 'generated_letter.created')
            ->first();
        $this->assertNotNull($generationAudit);
        $this->assertArrayNotHasKey('recipient_membership_id', $generationAudit->changes);
        Storage::disk('letter-private')->assertExists($generatedLetter->rendered_document_path);
    }

    public function test_reference_numbers_are_generated_server_side_and_reused_on_regeneration(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization('fisb');
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        $recipient = User::factory()->create(['name' => 'John Doe', 'status' => 'active']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'fields' => json_encode([
                    ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
                    ['key' => 'issue_date', 'label' => 'Issue date', 'type' => 'date', 'required' => true],
                ], JSON_THROW_ON_ERROR),
                'body_html' => '<p>{{recipient_name}}</p><table class="letter-template-table"><thead><tr><th>Detail</th></tr></thead><tbody><tr><td>Table content</td></tr></tbody></table><ol><li>Numbered content</li></ol><p>{{reference_number}}</p>',
            ]);

        $this->actingAs($requester)->withSession([
            'letter.organization_id' => $organizationId,
            'letter.locale' => 'en',
        ]);
        $this->get(route('letter-requests.create', $templateId))
            ->assertOk()
            ->assertDontSee('name="field_values[reference_number]"', false)
            ->assertSee('reference_number', false);

        $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => [
                'recipient_name' => $recipientMembershipId,
                'issue_date' => '2021-12-31',
                'reference_number' => 'FORGED',
            ],
        ])
            ->assertRedirect(route('letter-requests.create', $templateId))
            ->assertSessionHasErrors('field_values');
        $this->assertSame(0, DB::connection('letter')->table('letter_reference_sequences')->count());

        $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => [
                'recipient_name' => $recipientMembershipId,
                'issue_date' => '2021-12-31',
            ],
        ])->assertRedirect();

        $generatedLetter = DB::connection('letter')->table('generated_letters')->first();
        $this->assertNotNull($generatedLetter);
        $this->assertSame('FISB/HR/SW/2021/0001/JD', $generatedLetter->reference_number);
        $this->assertSame(
            'JD',
            DB::connection('core')->table('memberships')->where('id', $recipientMembershipId)->value('letter_person_code'),
        );
        $oldPath = $generatedLetter->rendered_document_path;
        Storage::disk('letter-private')->assertExists($oldPath);

        $this->withSession(['letter.locale' => 'ms'])
            ->post(route('generated-letters.regenerate', $generatedLetter->id))
            ->assertRedirect(route('generated-letters.index'));

        $regeneratedLetter = DB::connection('letter')->table('generated_letters')
            ->where('id', $generatedLetter->id)
            ->first();
        $this->assertSame($generatedLetter->reference_number, $regeneratedLetter->reference_number);
        $this->assertNotSame($oldPath, $regeneratedLetter->rendered_document_path);
        Storage::disk('letter-private')->assertMissing($oldPath);
        Storage::disk('letter-private')->assertExists($regeneratedLetter->rendered_document_path);
        $this->assertSame(1, DB::connection('letter')->table('letter_reference_sequences')->value('current_value'));

        $generateLetter = function (string $issueDate, string $scope) use (
            $templateId,
            $versionId,
            $recipientMembershipId,
        ): void {
            $this->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $versionId,
                'sub_organization_id' => $scope,
                'field_values' => [
                    'recipient_name' => $recipientMembershipId,
                    'issue_date' => $issueDate,
                ],
            ])->assertRedirect();
        };
        $generateLetter('2021-12-31', 'organization');
        $secondOrganizationLetter = DB::connection('letter')->table('generated_letters')
            ->where('reference_number', 'FISB/HR/SW/2021/0002/JD')
            ->first();
        $this->assertSame('FISB/HR/SW/2021/0002/JD', $secondOrganizationLetter->reference_number);

        $subOrganizationId = $this->createSubOrganization($organizationId, 'North Division');
        DB::connection('core')->table('memberships')
            ->where('id', $recipientMembershipId)
            ->update(['sub_organization_id' => $subOrganizationId]);
        $generateLetter('2021-12-31', $subOrganizationId);
        $subOrganizationLetter = DB::connection('letter')->table('generated_letters')
            ->where('sub_organization_id', $subOrganizationId)
            ->first();
        $this->assertSame('ND/HR/SW/2021/0001/JD', $subOrganizationLetter->reference_number);
        $generateLetter('2021-12-31', $subOrganizationId);
        $subOrganizationLetter = DB::connection('letter')->table('generated_letters')
            ->where('reference_number', 'ND/HR/SW/2021/0002/JD')
            ->first();
        $this->assertSame('ND/HR/SW/2021/0002/JD', $subOrganizationLetter->reference_number);

        DB::connection('core')->table('memberships')
            ->where('id', $recipientMembershipId)
            ->update(['sub_organization_id' => null]);
        $generateLetter('2022-01-01', 'organization');
        $nextYearLetter = DB::connection('letter')->table('generated_letters')
            ->where('reference_number', 'like', '%/2022/%')
            ->first();
        $this->assertSame('FISB/HR/SW/2022/0001/JD', $nextYearLetter->reference_number);
        $this->assertSame(3, DB::connection('letter')->table('letter_reference_sequences')->count());
    }

    public function test_person_and_entity_codes_handle_normalization_and_collisions(): void
    {
        $personCodes = app(LetterPersonCodeGenerator::class);
        $this->assertSame('EMO', $personCodes->generate('Éva-Marie O’Neil', 'MEM-1', static fn (string $code): bool => $code === ''));
        $this->assertSame('李小', $personCodes->generate('李 小龍', 'MEM-2', static fn (string $code): bool => $code === ''));
        $this->assertSame(
            'AS',
            $personCodes->generate(
                'Syazna Sulaiman',
                'MEM-3',
                static fn (string $code): bool => \in_array($code, ['SS', 'YS'], true),
            ),
        );

        $organizationId = $this->createOrganization('north-division');
        $subOrganizationId = $this->createSubOrganization($organizationId, 'North Division');
        $entityCodes = app(LetterEntityCodeResolver::class);
        $this->assertSame('ND', $entityCodes->resolve($organizationId, null));
        $this->assertSame('NODI', $entityCodes->resolve($organizationId, $subOrganizationId));
    }

    public function test_entity_codes_remain_unique_and_stable_when_organizations_and_subsidiaries_are_added(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization('north-division');
        $subOrganizationId = $this->createSubOrganization($organizationId, 'North Division');
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');

        $this->assertFalse(Schema::connection('core')->hasTable('letter_entity_codes'));
        $this->assertFalse(Schema::connection('core')->hasTable('letter_entity_code_allocator'));
        $entityCodes = app(LetterEntityCodeResolver::class);
        $organizationCode = 'ND';
        $subOrganizationCode = 'NODI';
        $this->assertDatabaseMissing('letter_entity_codes', [
            'entity_type' => 'organization',
            'entity_id' => $organizationId,
        ], 'letter');
        $this->assertDatabaseMissing('letter_entity_codes', [
            'entity_type' => 'sub_organization',
            'entity_id' => $subOrganizationId,
        ], 'letter');

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post('/syazna/organizations', [
                'name' => 'North District',
                'slug' => 'north-district',
                'state_codes' => ['SGR'],
                'plan' => 'outsourcing',
                'status' => 'active',
                'require_2fa_for_admin_hr' => '1',
            ])
            ->assertRedirectToRoute('syazna.organizations.index');

        $newOrganization = DB::connection('core')->table('organizations')
            ->where('slug', 'north-district')
            ->firstOrFail();
        $newOrganizationStoredCode = DB::connection('letter')->table('letter_entity_codes')
            ->where('entity_type', 'organization')
            ->where('entity_id', $newOrganization->id)
            ->value('code');
        $this->assertNotNull($newOrganizationStoredCode);
        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'organization',
            'entity_id' => $organizationId,
            'code' => $organizationCode,
        ], 'letter');
        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'sub_organization',
            'entity_id' => $subOrganizationId,
            'code' => $subOrganizationCode,
        ], 'letter');
        $newOrganizationCode = $entityCodes->resolve((string) $newOrganization->id, null);
        $this->assertSame($newOrganizationStoredCode, $newOrganizationCode);
        $this->assertNotSame($organizationCode, $newOrganizationCode);
        $this->assertSame($organizationCode, $entityCodes->resolve($organizationId, null));
        $this->assertSame($subOrganizationCode, $entityCodes->resolve($organizationId, $subOrganizationId));

        $this->post('/syazna/organizations/'.$organizationId.'/subsidiaries', [
            'sub_name' => 'North Division East',
            'sub_slug' => 'north-division-east',
            'sub_status' => 'active',
            'sub_state_codes' => ['SGR'],
            'sub_require_2fa_for_admin_hr' => '1',
        ])->assertRedirectToRoute('syazna.organizations.index');

        $newSubOrganization = DB::connection('core')->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->where('slug', 'north-division-east')
            ->firstOrFail();
        $newSubOrganizationStoredCode = DB::connection('letter')->table('letter_entity_codes')
            ->where('entity_type', 'sub_organization')
            ->where('entity_id', $newSubOrganization->id)
            ->value('code');
        $this->assertNotNull($newSubOrganizationStoredCode);
        $newSubOrganizationCode = $entityCodes->resolve($organizationId, (string) $newSubOrganization->id);
        $this->assertSame($newSubOrganizationStoredCode, $newSubOrganizationCode);
        $this->assertNotSame($organizationCode, $newSubOrganizationCode);
        $this->assertNotSame($subOrganizationCode, $newSubOrganizationCode);
        $this->assertNotSame($newOrganizationCode, $newSubOrganizationCode);
        $this->assertSame($organizationCode, $entityCodes->resolve($organizationId, null));
        $this->assertSame($subOrganizationCode, $entityCodes->resolve($organizationId, $subOrganizationId));

        DB::connection('core')->table('organizations')
            ->where('id', $organizationId)
            ->update(['slug' => 'north-division-renamed']);
        DB::connection('core')->table('sub_organizations')
            ->where('id', $subOrganizationId)
            ->update(['slug' => 'north-division-renamed']);

        $this->assertSame($organizationCode, $entityCodes->resolve($organizationId, null));
        $this->assertSame($subOrganizationCode, $entityCodes->resolve($organizationId, $subOrganizationId));
        $allCodes = $entityCodes->allCodes();
        $this->assertCount(\count($allCodes), array_unique($allCodes));
    }

    public function test_letter_entity_code_migration_moves_existing_assignments_from_core(): void
    {
        Schema::connection('letter')->dropIfExists('letter_entity_code_allocator');
        Schema::connection('letter')->dropIfExists('letter_entity_codes');

        Schema::connection('core')->create('letter_entity_codes', function (Blueprint $table): void {
            $table->string('entity_type', 32);
            $table->char('entity_id', 26);
            $table->string('code', 512)->unique();
            $table->timestamp('created_at')->nullable();
            $table->primary(['entity_type', 'entity_id']);
        });
        DB::connection('core')->table('letter_entity_codes')->insert([
            'entity_type' => 'organization',
            'entity_id' => '01J00000000000000000000000',
            'code' => 'LEGACY',
            'created_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_15_000002_create_letter_entity_codes.php');
        $migration->up();

        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'organization',
            'entity_id' => '01J00000000000000000000000',
            'code' => 'LEGACY',
        ], 'letter');
        $this->assertDatabaseHas('letter_entity_code_allocator', ['id' => 1], 'letter');
    }

    public function test_super_admin_can_backfill_missing_codes_without_changing_existing_assignments(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization('existing-code-organization');
        $otherOrganizationId = $this->createOrganization('new-code-organization');
        $subOrganizationId = $this->createSubOrganization($organizationId, 'Existing Subsidiary');
        $otherSubOrganizationId = $this->createSubOrganization($otherOrganizationId, 'New Subsidiary');
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        DB::connection('letter')->table('letter_entity_codes')->insert([
            [
                'entity_type' => 'organization',
                'entity_id' => $organizationId,
                'code' => 'KEEPORG',
                'created_at' => now(),
            ],
            [
                'entity_type' => 'sub_organization',
                'entity_id' => $subOrganizationId,
                'code' => 'KEEPSUB',
                'created_at' => now(),
            ],
        ]);

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/syazna/super-admin')
            ->assertOk()
            ->assertSee('Reference code backfill')
            ->assertSee('Backfill missing reference codes');

        $this->post('/syazna/super-admin/reference-codes/backfill')
            ->assertRedirectToRoute('syazna.super-admin.index')
            ->assertSessionHas('status', __('Reference code backfill complete: :assigned new codes assigned; :skipped existing codes left unchanged.', [
                'assigned' => 2,
                'skipped' => 2,
            ]));

        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'organization',
            'entity_id' => $organizationId,
            'code' => 'KEEPORG',
        ], 'letter');
        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'sub_organization',
            'entity_id' => $subOrganizationId,
            'code' => 'KEEPSUB',
        ], 'letter');
        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'organization',
            'entity_id' => $otherOrganizationId,
        ], 'letter');
        $this->assertDatabaseHas('letter_entity_codes', [
            'entity_type' => 'sub_organization',
            'entity_id' => $otherSubOrganizationId,
        ], 'letter');

        $this->post('/syazna/super-admin/reference-codes/backfill')
            ->assertRedirectToRoute('syazna.super-admin.index')
            ->assertSessionHas('status', __('Reference code backfill complete: :assigned new codes assigned; :skipped existing codes left unchanged.', [
                'assigned' => 0,
                'skipped' => 4,
            ]));
    }

    public function test_super_admin_page_and_backfill_action_are_forbidden_to_other_internal_users(): void
    {
        $internalUser = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => false,
        ]);
        $organizationId = $this->createOrganization();
        $this->giveMembership($internalUser, $organizationId, role: 'employee');

        $this->actingAs($internalUser)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/syazna/super-admin')
            ->assertForbidden();
        $this->get('/syazna/super-admin/dashboard')->assertForbidden();
        $this->post('/syazna/super-admin/reference-codes/backfill')
            ->assertForbidden();
        $this->get('/')
            ->assertOk()
            ->assertDontSee('href="'.route('syazna.super-admin.index').'"', false)
            ->assertDontSee('Reference codes');
    }

    public function test_super_admin_dashboard_shows_system_wide_statistics(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        User::factory()->create(['status' => 'inactive']);
        $firstOrganizationId = $this->createOrganization('dashboard-first-organization');
        $secondOrganizationId = $this->createOrganization('dashboard-second-organization');
        $subOrganizationId = $this->createSubOrganization($firstOrganizationId, 'Dashboard Division');
        $member = User::factory()->create(['status' => 'active']);
        $this->giveMembership($member, $firstOrganizationId);
        DB::connection('core')->table('memberships')
            ->where('user_id', $member->getAuthIdentifier())
            ->where('organization_id', $firstOrganizationId)
            ->update(['sub_organization_id' => $subOrganizationId]);
        [$publishedTemplateId, $publishedVersionId] = $this->createPublishedTemplate($firstOrganizationId);
        DB::connection('letter')->table('letter_templates')
            ->where('id', $publishedTemplateId)
            ->update(['sub_organization_id' => $subOrganizationId]);

        DB::connection('letter')->table('letter_templates')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $secondOrganizationId,
            'title' => 'Draft dashboard template',
            'category' => 'employment',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection('letter')->table('generated_letters')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $firstOrganizationId,
            'sub_organization_id' => $subOrganizationId,
            'template_id' => $publishedTemplateId,
            'template_version_id' => $publishedVersionId,
            'field_values' => '{}',
            'generated_at' => now(),
        ]);
        DB::connection('letter')->table('letter_system_settings')->insert([
            'organization_id' => $firstOrganizationId,
            'setting_key' => 'maintenance_mode',
            'setting_value' => '1',
        ]);

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $firstOrganizationId])
            ->get(route('syazna.super-admin.dashboard'))
            ->assertOk()
            ->assertViewHas('statistics', [
                'organizations' => 2,
                'activeOrganizations' => 2,
                'organizationsWithoutPublishedTemplates' => 1,
                'subOrganizations' => 1,
                'userAccounts' => 3,
                'activeAccounts' => 2,
                'superAdmins' => 1,
                'templates' => 2,
                'draftTemplates' => 1,
                'publishedTemplates' => 1,
                'generatedLetters' => 1,
                'generatedLettersLast30Days' => 1,
                'organizationsInMaintenance' => 1,
            ])
            ->assertViewHas('letterActivity', fn (array $activity): bool => count($activity) === 7
                && array_sum(array_column($activity, 'count')) === 1)
            ->assertViewHas('organizations', function ($organizations) use (
                $firstOrganizationId,
                $secondOrganizationId,
                $subOrganizationId,
            ): bool {
                $organizationCollection = $organizations->getCollection();
                $organization = $organizationCollection->firstWhere('id', $firstOrganizationId);
                $organizationWithoutTemplates = $organizationCollection->firstWhere('id', $secondOrganizationId);
                $subsidiary = $organization?->subsidiaries->firstWhere('id', $subOrganizationId);

                return $organization !== null
                    && $organization->active_members === 1
                    && $organization->published_templates === 1
                    && $organization->total_templates === 1
                    && $organization->recent_letters === 1
                    && $subsidiary !== null
                    && $subsidiary->active_members === 1
                    && $subsidiary->published_templates === 1
                    && $subsidiary->total_templates === 1
                    && $subsidiary->recent_letters === 1
                    && $organizationWithoutTemplates !== null
                    && $organizationWithoutTemplates->published_templates === 0;
            })
            ->assertSee('Super admin dashboard')
            ->assertSee('Reference code tools')
            ->assertSee('href="'.route('syazna.super-admin.index').'"', false)
            ->assertSee('Organization overview')
            ->assertSee('Needs attention');
    }

    public function test_super_admin_organization_overview_paginates_five_and_keeps_filters(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);

        for ($index = 0; $index < 6; $index++) {
            $this->createOrganization('dashboard-page-'.$index);
        }
        $inactiveOrganizationId = $this->createOrganization('dashboard-page-inactive');
        DB::connection('core')->table('organizations')
            ->where('id', $inactiveOrganizationId)
            ->update(['status' => 'inactive']);
        $this->createOrganization('dashboard-customer', isInternal: false);

        $this->actingAs($superAdmin)
            ->get(route('syazna.super-admin.dashboard', [
                'status' => 'active',
                'type' => 'internal',
            ]))
            ->assertOk()
            ->assertViewHas('organizations', fn ($organizations): bool => $organizations->count() === 5
                && $organizations->total() === 6
                && $organizations->currentPage() === 1);

        $this->get(route('syazna.super-admin.dashboard', [
            'status' => 'active',
            'type' => 'internal',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertViewHas('organizations', function ($organizations): bool {
                parse_str((string) parse_url($organizations->url(1), PHP_URL_QUERY), $query);

                return $organizations->count() === 1
                    && $organizations->total() === 6
                    && $organizations->currentPage() === 2
                    && $query === ['status' => 'active', 'type' => 'internal', 'page' => '1'];
            });
    }

    public function test_super_admin_organization_search_matches_subsidiary_name(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $matchingOrganizationId = $this->createOrganization('dashboard-search-customer', isInternal: false);
        $this->createSubOrganization($matchingOrganizationId, 'Distinctive Operations Division');
        $this->createSubOrganization(
            $this->createOrganization('dashboard-search-other'),
            'Unrelated Division',
        );

        $this->actingAs($superAdmin)
            ->get(route('syazna.super-admin.dashboard', [
                'search' => 'Distinctive Operations',
                'type' => 'customer',
            ]))
            ->assertOk()
            ->assertViewHas('organizations', fn ($organizations): bool => $organizations->total() === 1
                && $organizations->getCollection()->first()->id === $matchingOrganizationId);
    }

    public function test_super_admin_can_manage_an_organization_from_the_dashboard_overview(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization('dashboard-manage-workspace');

        $this->actingAs($superAdmin)
            ->get(route('syazna.super-admin.dashboard'))
            ->assertOk()
            ->assertSee('Manage workspace')
            ->assertSee('name="organization_id" value="'.$organizationId.'"', false);

        $this->post(route('organizations.switch'), [
            'organization_id' => $organizationId,
        ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('letter.organization_id', $organizationId);
    }

    public function test_person_code_backfill_covers_active_memberships_and_keeps_codes_stable(): void
    {
        $organizationId = $this->createOrganization();
        $firstPerson = User::factory()->create(['name' => 'Syazna Sulaiman', 'status' => 'active']);
        $secondPerson = User::factory()->create(['name' => 'Syazna Sulaiman', 'status' => 'active']);
        $inactivePerson = User::factory()->create(['name' => 'Inactive Member', 'status' => 'active']);
        $this->giveMembership($firstPerson, $organizationId);
        $this->giveMembership($secondPerson, $organizationId);
        $this->giveMembership($inactivePerson, $organizationId, status: 'inactive');

        $personCodes = app(CoreMembershipLetterPersonCode::class);
        $this->assertSame(2, $personCodes->backfillActiveMemberships());
        $firstMembershipId = $this->membershipId($firstPerson, $organizationId);
        $secondMembershipId = $this->membershipId($secondPerson, $organizationId);
        $inactiveMembershipId = $this->membershipId($inactivePerson, $organizationId);
        $firstCode = DB::connection('core')->table('memberships')->where('id', $firstMembershipId)->value('letter_person_code');
        $secondCode = DB::connection('core')->table('memberships')->where('id', $secondMembershipId)->value('letter_person_code');
        $this->assertSame('SS', $firstCode);
        $this->assertSame('YS', $secondCode);
        $this->assertNull(DB::connection('core')->table('memberships')->where('id', $inactiveMembershipId)->value('letter_person_code'));

        DB::connection('core')->table('users')->where('id', $firstPerson->getAuthIdentifier())->update(['name' => 'Changed Name']);
        $this->assertSame($firstCode, $personCodes->ensureForMembership($organizationId, $firstMembershipId));
        DB::connection('core')->table('memberships')->where('id', $inactiveMembershipId)->update(['status' => 'active']);
        $this->assertSame(1, $personCodes->backfillActiveMemberships());
        $this->assertNotNull(DB::connection('core')->table('memberships')->where('id', $inactiveMembershipId)->value('letter_person_code'));
    }

    public function test_template_member_data_fields_are_required_autofilled_and_limited_to_used_placeholders(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        $recipient = User::factory()->create(['status' => 'active', 'name' => 'Profile Recipient']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        $departmentId = (string) Str::ulid();
        DB::connection('core')->table('departments')->insert([
            'id' => $departmentId,
            'organization_id' => $organizationId,
            'sub_organization_id' => null,
            'scope_id' => $organizationId,
            'name' => 'Finance',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection('core')->table('memberships')
            ->where('id', $recipientMembershipId)
            ->update([
                'employee_no' => 'EMP-104',
                'job_title' => 'Finance Manager',
                'department_id' => $departmentId,
                'join_date' => '2024-02-03',
                'probation_end_date' => '2024-05-03',
                'gender' => 'female',
                'marital_status' => 'married',
                'home_address' => '12 Main Street',
                'address_line_1' => '12 Main Street',
                'address_line_2' => 'Taman Example',
                'address_line_3' => '',
                'last_working_date' => '2026-03-31',
                'phone_number' => '0123456789',
                'identification_number' => 'ID-104',
            ]);

        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        $fields = [
            ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ['key' => 'staff_id', 'label' => 'Staff ID', 'type' => 'text', 'required' => false],
            ['key' => 'employee_no', 'label' => 'Employee number', 'type' => 'number', 'required' => false],
            ['key' => 'job_title', 'label' => 'Job title', 'type' => 'text', 'required' => false],
            ['key' => 'department', 'label' => 'Department', 'type' => 'text', 'required' => false],
            ['key' => 'probation_end_date', 'label' => 'Probation end date', 'type' => 'date', 'required' => false],
            ['key' => 'join_date', 'label' => 'Join date', 'type' => 'date', 'required' => false],
            ['key' => 'gender', 'label' => 'Gender', 'type' => 'text', 'required' => false],
            ['key' => 'marital_status', 'label' => 'Marital status', 'type' => 'text', 'required' => false],
            ['key' => 'home_address', 'label' => 'Home address', 'type' => 'textarea', 'required' => false],
            ['key' => 'address_line_1', 'label' => 'Address line 1', 'type' => 'text', 'required' => false],
            ['key' => 'address_line_2', 'label' => 'Address line 2', 'type' => 'text', 'required' => false],
            ['key' => 'address_line_3', 'label' => 'Address line 3', 'type' => 'text', 'required' => true],
            ['key' => 'last_working_date', 'label' => 'Last working date', 'type' => 'date', 'required' => false],
            ['key' => 'phone_number', 'label' => 'Phone number', 'type' => 'text', 'required' => false],
            ['key' => 'ic_number', 'label' => 'IC Number', 'type' => 'text', 'required' => false],
            ['key' => 'identification_number', 'label' => 'Identification number', 'type' => 'text', 'required' => false],
        ];
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'fields' => json_encode($fields, JSON_THROW_ON_ERROR),
                'body_html' => '<p>{{recipient_name}} · {{staff_id}} · {{employee_no}} · {{job_title}} · {{probation_end_date}} · {{join_date}} · {{gender}} · {{marital_status}} · {{home_address}} · {{address_line_1}} · {{address_line_2}} · {{address_line_3}} · {{last_working_date}} · {{phone_number}} · {{ic_number}} · {{identification_number}}</p>',
            ]);

        $this->actingAs($requester)->withSession(['letter.organization_id' => $organizationId]);
        $this->get(route('letter-requests.create', $templateId))
            ->assertOk()
            ->assertSee('data-member-data-field="staff_id"', false)
            ->assertDontSee('readonly required data-member-data-field="staff_id"', false)
            ->assertSee('data-member-data-field="employee_no"', false)
            ->assertSee('readonly required data-member-data-field="employee_no"', false)
            ->assertSee('type="date"', false)
            ->assertSee('type="tel"', false)
            ->assertSee('data-member-data-field="ic_number"', false)
            ->assertDontSee('readonly required data-member-data-field="ic_number"', false)
            ->assertSee('id="field-home_address"', false)
            ->assertSee('data-member-data-field="address_line_1"', false)
            ->assertSee('data-member-data-field="address_line_2"', false)
            ->assertSee('data-member-data-field="address_line_3"', false)
            ->assertDontSee('readonly required data-member-data-field="address_line_3"', false)
            ->assertDontSee('id="field-department"', false);

        $response = $this->getJson(route('letter-requests.recipient-data', $templateId).'?'.http_build_query([
            'template_version_id' => $versionId,
            'recipient_membership_id' => $recipientMembershipId,
        ]));
        $response->assertOk()->assertExactJson([
            'values' => [
                'staff_id' => 'EMP-104',
                'employee_no' => 'EMP-104',
                'job_title' => 'Finance Manager',
                'probation_end_date' => '2024-05-03',
                'join_date' => '2024-02-03',
                'gender' => 'Female',
                'marital_status' => 'Married',
                'home_address' => '12 Main Street',
                'address_line_1' => '12 Main Street',
                'address_line_2' => 'Taman Example',
                'address_line_3' => '',
                'last_working_date' => '2026-03-31',
                'phone_number' => '0123456789',
                'ic_number' => 'ID-104',
                'identification_number' => 'ID-104',
            ],
        ]);

        $otherOrganizationId = $this->createOrganization('member-data-other-org');
        $externalRecipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($externalRecipient, $otherOrganizationId);
        $this->getJson(route('letter-requests.recipient-data', $templateId).'?'.http_build_query([
            'template_version_id' => $versionId,
            'recipient_membership_id' => $this->membershipId($externalRecipient, $otherOrganizationId),
        ]))->assertUnprocessable();

        $response = $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => [
                'recipient_name' => $recipientMembershipId,
                'staff_id' => 'FORGED',
                'ic_number' => 'FORGED',
                'employee_no' => 'FORGED',
                'address_line_1' => 'FORGED',
                'last_working_date' => '2000-01-01',
            ],
        ]);

        $generatedLetter = DB::connection('letter')->table('generated_letters')->first();
        $this->assertNotNull($generatedLetter);
        $response->assertRedirect(route('generated-letters.download', $generatedLetter->id));
        $fieldValues = json_decode($generatedLetter->field_values, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('EMP-104', $fieldValues['employee_no']);
        $this->assertSame('EMP-104', $fieldValues['staff_id']);
        $this->assertSame('ID-104', $fieldValues['ic_number']);
        $this->assertSame('2026-03-31', $fieldValues['last_working_date']);
        $this->assertSame('12 Main Street', $fieldValues['address_line_1']);
        $this->assertSame('Taman Example', $fieldValues['address_line_2']);
        $this->assertSame('', $fieldValues['address_line_3']);
        $this->assertArrayNotHasKey('department', $fieldValues);

        $recipientWithoutStaffId = User::factory()->create(['status' => 'active']);
        $this->giveMembership($recipientWithoutStaffId, $organizationId);
        $recipientWithoutStaffIdMembershipId = $this->membershipId($recipientWithoutStaffId, $organizationId);
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'fields' => json_encode([
                    ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
                    ['key' => 'staff_id', 'label' => 'Staff ID', 'type' => 'text', 'required' => true],
                ], JSON_THROW_ON_ERROR),
                'body_html' => '<p>{{recipient_name}} · {{staff_id}}</p>',
            ]);
        $this->getJson(route('letter-requests.recipient-data', $templateId).'?'.http_build_query([
            'template_version_id' => $versionId,
            'recipient_membership_id' => $recipientWithoutStaffIdMembershipId,
        ]))->assertOk()->assertExactJson(['values' => []]);

        $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => [
                'recipient_name' => $recipientWithoutStaffIdMembershipId,
                'staff_id' => 'MANUAL-104',
            ],
        ])->assertRedirect();
        $fallbackGeneratedLetter = DB::connection('letter')->table('generated_letters')
            ->where('template_id', $templateId)
            ->where('id', '!=', $generatedLetter->id)
            ->first();
        $this->assertNotNull($fallbackGeneratedLetter);
        $fallbackFieldValues = json_decode($fallbackGeneratedLetter->field_values, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('MANUAL-104', $fallbackFieldValues['staff_id']);
    }

    public function test_date_fields_render_as_localized_long_dates_without_changing_other_values(): void
    {
        $content = app(LetterTemplateContent::class);
        $fields = [
            ['key' => 'letter_date', 'label' => 'Letter date', 'type' => 'date', 'required' => true],
            ['key' => 'reference', 'label' => 'Reference', 'type' => 'text', 'required' => true],
        ];
        $html = '<p>{{letter_date}} — {{reference}}</p>';
        $values = [
            'letter_date' => '2026-12-31',
            'reference' => 'REF-2026',
        ];

        $this->assertSame(
            '<p>31 December 2026 — REF-2026</p>',
            $content->render($html, $values, $fields, 'en'),
        );
        $this->assertSame(
            '<p>31 Disember 2026 — REF-2026</p>',
            $content->render($html, $values, $fields, 'ms'),
        );
        $this->assertSame('2026-12-31', $values['letter_date']);
    }

    public function test_template_layout_table_classes_survive_sanitization(): void
    {
        $content = app(LetterTemplateContent::class);
        $html = '<table class="letter-details-table"><tbody><tr><td>Label</td><td>Value</td></tr></tbody></table>'
            .'<table class="letter-space-between"><tbody><tr><td>Left</td>'
            .'<td style="text-align:right">Right</td></tr></tbody></table>'
            .'<ul><li>Bullet item</li></ul><ol><li>Numbered item</li></ol>'
            .'<ol><li data-letter-marker-bold="true" data-letter-marker-italic="true" '
            .'data-letter-marker-underline="true" data-letter-marker-invalid="true">Styled numbered item</li></ol>'
            .'<table class="letter-template-table"><tbody><tr><td>Cell</td></tr></tbody></table>';

        $sanitizedHtml = $content->sanitizeHtml($html);

        $this->assertStringContainsString('class="letter-details-table"', $sanitizedHtml);
        $this->assertStringContainsString('class="letter-space-between"', $sanitizedHtml);
        $this->assertStringContainsString('class="letter-template-table"', $sanitizedHtml);
        $this->assertStringContainsString('<ul><li>Bullet item</li></ul>', $sanitizedHtml);
        $this->assertStringContainsString('<ol><li data-letter-list-number="1">Numbered item</li></ol>', $sanitizedHtml);
        $this->assertStringContainsString('data-letter-marker-bold="true"', $sanitizedHtml);
        $this->assertStringContainsString('data-letter-marker-italic="true"', $sanitizedHtml);
        $this->assertStringContainsString('data-letter-marker-underline="true"', $sanitizedHtml);
        $this->assertStringNotContainsString('data-letter-marker-invalid', $sanitizedHtml);
        $this->assertStringContainsString('style="text-align:right"', $sanitizedHtml);
    }

    public function test_template_content_font_sizes_are_standardized_to_the_section_wrapper(): void
    {
        $html = '<div style="font-family:Times New Roman;font-size:11pt;line-height:17.05pt">'
            .'<p><span style="font-size:14.6667px">Large text</span>'
            .'<span style="font-size:9pt;text-align:center">Small text</span></p>'
            .'<div style="font-size:8pt">Nested size</div></div>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringContainsString('font-family:times new roman;font-size:11pt;line-height:17.05pt', $sanitizedHtml);
        $this->assertStringNotContainsString('14.6667px', $sanitizedHtml);
        $this->assertStringNotContainsString('font-size:9pt', $sanitizedHtml);
        $this->assertStringNotContainsString('font-size:8pt', $sanitizedHtml);
        $this->assertSame(1, substr_count($sanitizedHtml, 'font-size'));
        $this->assertStringContainsString('<span>Large text</span>', $sanitizedHtml);
        $this->assertStringContainsString('<span style="text-align:center">Small text</span>', $sanitizedHtml);
    }

    public function test_indented_ordered_lists_are_nested_under_their_parent_item(): void
    {
        $content = app(LetterTemplateContent::class);
        $html = '<ol><li>Parent</li><ol><li>Child</li><ol><li>Grandchild</li></ol></ol>'
            .'<li>Next parent</li></ol>';

        $sanitizedHtml = $content->sanitizeHtml($html);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $document->loadHTML(
                '<!doctype html><html><body><div id="list-test">'.$sanitizedHtml.'</div></body></html>',
                LIBXML_NONET,
            );
            $container = $document->getElementById('list-test');
            $this->assertInstanceOf(\DOMElement::class, $container);
            $topLevelList = $container->firstElementChild;
            $this->assertInstanceOf(\DOMElement::class, $topLevelList);
            $parentItem = $topLevelList->firstElementChild;
            $this->assertInstanceOf(\DOMElement::class, $parentItem);
            $childList = $parentItem->firstElementChild;
            $this->assertInstanceOf(\DOMElement::class, $childList);
            $childItem = $childList->firstElementChild;
            $this->assertInstanceOf(\DOMElement::class, $childItem);
            $grandchildList = $childItem->firstElementChild;
            $this->assertInstanceOf(\DOMElement::class, $grandchildList);
            $this->assertSame('ol', strtolower($grandchildList->tagName));
            $this->assertSame('Next parent', trim($topLevelList->lastElementChild->textContent));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    public function test_ordered_list_markers_continue_and_promote_empty_nested_containers(): void
    {
        $html = '<ol start="4"><li data-letter-list-number="999">Parent<ol><li>Child</li>'
            .'<li><ol><li>Grandchild</li><li>Next grandchild</li></ol></li><li>Next child</li></ol></li></ol>'
            .'<p>Unnumbered content</p><ol start="9"><li>Continued item</li></ol>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringContainsString('<ol><li data-letter-list-number="1">Parent', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.1">Child</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.2">Grandchild</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.3">Next grandchild</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.4">Next child</li>', $sanitizedHtml);
        $this->assertStringNotContainsString('data-letter-list-container', $sanitizedHtml);
        $this->assertStringContainsString(
            '<ol start="9"><li data-letter-list-number="9">Continued item</li></ol>',
            $sanitizedHtml,
        );
    }

    public function test_stale_nested_list_starts_are_reset_for_each_section(): void
    {
        $html = '<ol><li>Cuti Umum<ol start="10"><li>Anda layak</li><li>Kedua</li></ol></li>'
            .'<li>Cuti Istimewa<ol start="11"><li>Faedah</li>'
            .'<li>Syarikat<ol start="12"><li>Kematian</li></ol></li>'
            .'<li>Syarikat<ol start="13"><li>Perkahwinan</li></ol></li></ol></li></ol>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringContainsString('<ol><li data-letter-list-number="1">Cuti Umum', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.1">Anda layak</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.2">Kedua</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2">Cuti Istimewa', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2.1">Faedah</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2.2">Syarikat', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2.2.1">Kematian</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2.3">Syarikat', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2.3.1">Perkahwinan</li>', $sanitizedHtml);
        $this->assertStringNotContainsString('start="10"', $sanitizedHtml);
        $this->assertStringNotContainsString('start="11"', $sanitizedHtml);
        $this->assertStringNotContainsString('start="12"', $sanitizedHtml);
        $this->assertStringNotContainsString('start="13"', $sanitizedHtml);
    }

    public function test_nested_ordered_items_without_a_parent_heading_are_promoted(): void
    {
        $html = '<ol><li>Sixth heading<ol><li>Sixth detail</li></ol></li>'
            .'<li><ol><li>Seventh heading</li></ol></li></ol>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringContainsString('<li data-letter-list-number="1">Sixth heading', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="1.1">Sixth detail</li>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2">Seventh heading</li>', $sanitizedHtml);
        $this->assertStringNotContainsString('2.1', $sanitizedHtml);
    }

    public function test_ordered_list_numbers_continue_across_sibling_lists_and_never_repeat(): void
    {
        $html = '<ol><li>Section<ol><li>First</li></ol><ol><li>Second</li></ol></li><li>Next section</li></ol>'
            .'<p>Interlude</p><ol start="2"><li>Must continue after the previous list</li></ol>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringContainsString('<li data-letter-list-number="1.1">First</li>', $sanitizedHtml);
        $this->assertStringContainsString('<ol start="2"><li data-letter-list-number="1.2">Second</li></ol>', $sanitizedHtml);
        $this->assertStringContainsString('<li data-letter-list-number="2">Next section</li>', $sanitizedHtml);
        $this->assertStringContainsString(
            '<ol start="3"><li data-letter-list-number="3">Must continue after the previous list</li></ol>',
            $sanitizedHtml,
        );
    }

    public function test_ordered_list_ignores_orphan_starts_without_a_prior_list(): void
    {
        $html = '<ol start="2"><li>First list<ol start="2"><li>First nested</li></ol></li></ol>';

        $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);

        $this->assertStringNotContainsString('start="2"', $sanitizedHtml);
        $this->assertStringContainsString('<ol><li data-letter-list-number="1">First list', $sanitizedHtml);
        $this->assertStringContainsString('<ol><li data-letter-list-number="1.1">First nested</li></ol>', $sanitizedHtml);
    }

    public function test_docx_ordered_lists_use_hierarchical_decimal_numbering(): void
    {
        $temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'syazna-docx-'.Str::random(16);
        $cacheDirectory = $temporaryStorage.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'data';
        $this->assertTrue(mkdir($cacheDirectory, 0700, true) || is_dir($cacheDirectory));

        $previousStoragePath = $this->app->storagePath();
        $this->app->useStoragePath($temporaryStorage);
        try {
            $html = '<ol><li>Parent</li><ol><li>Child</li><ol><li>Grandchild</li>'
                .'<ol><li>Great grandchild</li></ol></ol></ol><li>Next parent</li></ol>'
                .'<p>Unnumbered content</p><ol start="3"><li>Continued parent</li></ol>';
            $sanitizedHtml = app(LetterTemplateContent::class)->sanitizeHtml($html);
            $docx = app(TemplateDocxRenderer::class)->render($sanitizedHtml);
            $docxPath = $temporaryStorage.DIRECTORY_SEPARATOR.'numbering.docx';
            $this->assertSame(\strlen($docx), file_put_contents($docxPath, $docx));

            $archive = new \ZipArchive;
            if ($archive->open($docxPath) !== true) {
                $this->fail('The DOCX numbering test document could not be opened.');
            }

            try {
                $numberingXml = $archive->getFromName('word/numbering.xml');
                $documentXml = $archive->getFromName('word/document.xml');
                $this->assertIsString($numberingXml);
                $this->assertIsString($documentXml);
            } finally {
                $archive->close();
            }

            $numberingDocument = new \DOMDocument('1.0', 'UTF-8');
            $this->assertTrue($numberingDocument->loadXML($numberingXml, LIBXML_NONET));
            $numberingXPath = new \DOMXPath($numberingDocument);
            $numberingXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $abstractNumbers = $numberingXPath->query(
                '/w:numbering/w:abstractNum[w:lvl[@w:ilvl="0"]/w:numFmt[@w:val="decimal"]]',
            );
            $this->assertNotFalse($abstractNumbers);
            $hierarchicalAbstractNumber = null;
            foreach ($abstractNumbers as $abstractNumber) {
                $candidateLevels = $numberingXPath->query('./w:lvl', $abstractNumber);
                if ($candidateLevels !== false && $candidateLevels->length >= 4) {
                    $hierarchicalAbstractNumber = $abstractNumber;
                    break;
                }
            }
            $this->assertInstanceOf(\DOMElement::class, $hierarchicalAbstractNumber);
            $levels = $numberingXPath->query('./w:lvl', $hierarchicalAbstractNumber);
            $this->assertNotFalse($levels);

            $levelLabels = [];
            $levelIndents = [];
            foreach ($levels as $levelNode) {
                if (! $levelNode instanceof \DOMElement) {
                    $this->fail('The DOCX numbering level is invalid.');
                }
                $level = $levelNode;
                $levelIndex = $level->getAttributeNS(
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'ilvl',
                );
                $label = $level->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'lvlText',
                )->item(0);
                $this->assertInstanceOf(\DOMElement::class, $label);
                if (! $label instanceof \DOMElement) {
                    $this->fail('The DOCX numbering label is invalid.');
                }
                $levelLabels[$levelIndex] = $label->getAttributeNS(
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'val',
                );
                $indent = $level->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
                    'ind',
                )->item(0);
                $this->assertInstanceOf(\DOMElement::class, $indent);
                if (! $indent instanceof \DOMElement) {
                    $this->fail('The DOCX numbering indent is invalid.');
                }
                $levelIndents[$levelIndex] = [
                    $indent->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'left'),
                    $indent->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'hanging'),
                ];
            }

            $this->assertSame([
                '%1.  ',
                '%1.%2.  ',
                '%1.%2.%3.  ',
                '%1.%2.%3.%4.  ',
            ], \array_slice($levelLabels, 0, 4));
            $this->assertSame([
                ['385', '330'],
                ['770', '330'],
                ['1155', '330'],
                ['1540', '330'],
            ], \array_slice($levelIndents, 0, 4, true));

            $document = new \DOMDocument('1.0', 'UTF-8');
            $this->assertTrue($document->loadXML($documentXml, LIBXML_NONET));
            $documentXPath = new \DOMXPath($document);
            $documentXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphs = $documentXPath->query('/w:document/w:body/w:p');
            $itemLevels = [];
            foreach ($paragraphs as $paragraph) {
                $text = '';
                foreach ($documentXPath->query('.//w:t', $paragraph) as $textNode) {
                    $text .= $textNode->textContent;
                }
                if (! \in_array(
                    $text,
                    ['Parent', 'Child', 'Grandchild', 'Great grandchild', 'Next parent', 'Continued parent'],
                    true,
                )) {
                    continue;
                }

                $itemLevels[$text] = $documentXPath->evaluate(
                    'string(./w:pPr/w:numPr/w:ilvl/@w:val)',
                    $paragraph,
                );
            }

            $this->assertSame([
                'Parent' => '0',
                'Child' => '1',
                'Grandchild' => '2',
                'Great grandchild' => '3',
                'Next parent' => '0',
                'Continued parent' => '0',
            ], $itemLevels);
            $continuedNumberId = $documentXPath->evaluate(
                'string(/w:document/w:body/w:p[.//w:t="Continued parent"]/w:pPr/w:numPr/w:numId/@w:val)',
            );
            $this->assertNotSame('', $continuedNumberId);
            $continuedAbstractId = $numberingXPath->evaluate(
                'string(/w:numbering/w:num[@w:numId="'.$continuedNumberId.'"]/w:abstractNumId/@w:val)',
            );
            $continuedStart = $numberingXPath->evaluate(
                'string(/w:numbering/w:abstractNum[@w:abstractNumId="'.$continuedAbstractId.'"]/w:lvl[@w:ilvl="0"]/w:start/@w:val)',
            );
            $this->assertSame('3', $continuedStart);
        } finally {
            $this->app->useStoragePath($previousStoragePath);
            File::deleteDirectory($temporaryStorage);
        }
    }

    public function test_docx_artwork_reserves_clearance_before_body_content(): void
    {
        $temporaryStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'syazna-docx-layout-'.Str::random(16);
        $cacheDirectory = $temporaryStorage.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'data';
        $this->assertTrue(mkdir($cacheDirectory, 0700, true) || is_dir($cacheDirectory));

        $previousStoragePath = $this->app->storagePath();
        $this->app->useStoragePath($temporaryStorage);
        try {
            $artwork = 'data:image/webp;base64,'.base64_encode($this->webpArtworkBytes(250));
            $header = '<img src="'.$artwork.'" alt="Header" data-template-artwork="header">';
            $footer = '<img src="'.$artwork.'" alt="Footer" data-template-artwork="footer">';
            $docx = app(TemplateDocxRenderer::class)->render('<p>Body content</p>', $header, $footer);
            $docxPath = $temporaryStorage.DIRECTORY_SEPARATOR.'layout.docx';
            $this->assertSame(\strlen($docx), file_put_contents($docxPath, $docx));

            $archive = new \ZipArchive;
            $this->assertSame(true, $archive->open($docxPath));
            try {
                $documentXml = $archive->getFromName('word/document.xml');
                $this->assertIsString($documentXml);
            } finally {
                $archive->close();
            }

            $document = new \DOMDocument('1.0', 'UTF-8');
            $this->assertTrue($document->loadXML($documentXml, LIBXML_NONET));
            $xpath = new \DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $topMargin = (int) $xpath->evaluate('string(/w:document/w:body/w:sectPr/w:pgMar/@w:top)');
            $bottomMargin = (int) $xpath->evaluate('string(/w:document/w:body/w:sectPr/w:pgMar/@w:bottom)');

            $this->assertGreaterThanOrEqual(1540, $topMargin);
            $this->assertGreaterThanOrEqual(1540, $bottomMargin);
        } finally {
            $this->app->useStoragePath($previousStoragePath);
            File::deleteDirectory($temporaryStorage);
        }
    }

    public function test_used_member_data_field_requires_a_saved_recipient_value(): void
    {
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        $recipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'fields' => json_encode([
                    ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
                    ['key' => 'employee_no', 'label' => 'Employee number', 'type' => 'text', 'required' => false],
                ], JSON_THROW_ON_ERROR),
                'body_html' => '<p>{{recipient_name}} {{employee_no}}</p>',
            ]);

        $this->actingAs($requester)
            ->withSession(['letter.organization_id' => $organizationId])
            ->from(route('letter-requests.create', $templateId))
            ->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $versionId,
                'sub_organization_id' => 'organization',
                'field_values' => [
                    'recipient_name' => $recipientMembershipId,
                    'employee_no' => 'Client supplied value',
                ],
            ])
            ->assertRedirect(route('letter-requests.create', $templateId))
            ->assertSessionHasErrors('field_values.employee_no');
        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());
    }

    public function test_template_download_provides_pdf_and_docx_for_the_active_organization(): void
    {
        $organizationId = $this->createOrganization();
        $user = User::factory()->create(['status' => 'active']);
        $this->giveMembership($user, $organizationId, role: 'hr');
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        $headerArtwork = 'data:image/webp;base64,'.base64_encode($this->webpArtworkBytes(319));
        $footerArtwork = 'data:image/webp;base64,'.base64_encode($this->webpArtworkBytes(235));
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $versionId)
            ->update([
                'header_html' => '<div style="font-family:Times New Roman;font-size:10pt;line-height:13pt"><p>Header details</p><p>Second header line</p><p>Third header line</p><p>Fourth header line</p><img src="'.$headerArtwork.'" alt="Header artwork" data-template-artwork="header"></div>',
                'body_html' => '<div style="font-family:Times New Roman;font-size:12pt;line-height:18.6pt"><div>Dear {{recipient_name}},<br>Follow-up</div><p>Second paragraph</p></div>',
                'footer_html' => '<div style="font-family:Times New Roman;font-size:9pt;line-height:11.7pt"><p>Confidential</p><img src="'.$footerArtwork.'" alt="Footer artwork" data-template-artwork="footer"></div>',
            ]);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('templates.index'))
            ->assertOk()
            ->assertSee(route('templates.download', [$templateId, 'pdf']), false)
            ->assertSee(route('templates.download', [$templateId, 'docx']), false)
            ->assertSee('Download DOCX');

        $pdfResponse = $this->get(route('templates.download', [$templateId, 'pdf']));
        $pdfResponse->assertOk()
            ->assertDownload('test-letter.pdf')
            ->assertHeader('content-type', 'application/pdf');
        $pdf = $pdfResponse->streamedContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        preg_match_all('/\/BaseFont\s*\/([A-Za-z0-9-]+)/', $pdf, $pdfFonts);
        $this->assertContains('Times-Roman', $pdfFonts[1]);
        $this->assertGreaterThanOrEqual(2, substr_count($pdf, '/Subtype /Image'));

        $docxResponse = $this->get(route('templates.download', [$templateId, 'docx']));
        $docxResponse->assertOk()
            ->assertDownload('test-letter.docx')
            ->assertHeader(
                'content-type',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            );
        $docx = $docxResponse->streamedContent();
        $this->assertStringStartsWith("PK\x03\x04", $docx);

        $docxPath = tempnam(storage_path('framework/cache/data'), 'template-export-test-');
        $this->assertIsString($docxPath);
        $this->assertSame(strlen($docx), file_put_contents($docxPath, $docx));

        $archive = new \ZipArchive;
        $opened = $archive->open($docxPath);
        if ($opened !== true) {
            unlink($docxPath);
            $this->fail('The DOCX download is not a valid ZIP archive.');
        }

        try {
            $documentXml = $archive->getFromName('word/document.xml');
            $headerXml = $archive->getFromName('word/header1.xml');
            $footerXml = $archive->getFromName('word/footer1.xml');
            $this->assertIsString($documentXml);
            $this->assertStringContainsString('{{recipient_name}}', $documentXml);
            $this->assertStringContainsString('w:ascii="Times New Roman"', $documentXml);
            $this->assertStringContainsString('w:sz w:val="24"', $documentXml);
            $this->assertSame(2, preg_match_all('/w:line="372(?:\.\d+)?"/', $documentXml));
            $this->assertStringContainsString('w:after="156"', $documentXml);
            $this->assertStringContainsString('w:top="1930"', $documentXml);
            $this->assertStringContainsString('w:bottom="1299"', $documentXml);
            $this->assertStringNotContainsString('w:top="1299"', $documentXml);
            $this->assertIsString($headerXml);
            $this->assertStringContainsString('Header details', $headerXml);
            $this->assertStringContainsString('w:ascii="Times New Roman"', $headerXml);
            $this->assertStringContainsString('w:line="260"', $headerXml);
            $this->assertStringContainsString('imagedata', $headerXml);
            $this->assertStringContainsString('width:595.28pt', $headerXml);
            $this->assertStringContainsString('height:76.57pt', $headerXml);
            $this->assertStringContainsString('mso-position-horizontal-relative:page', $headerXml);
            $this->assertIsString($footerXml);
            $this->assertStringContainsString('w:ascii="Times New Roman"', $footerXml);
            preg_match('/w:line="([0-9.]+)"/', $footerXml, $footerLineHeight);
            $this->assertEqualsWithDelta(234.0, (float) ($footerLineHeight[1] ?? 0), 0.1);
            $this->assertStringContainsString('imagedata', $footerXml);
            $this->assertStringContainsString('width:595.28pt', $footerXml);
            $this->assertStringContainsString('height:56.41pt', $footerXml);
            $this->assertStringContainsString('mso-position-vertical-relative:page', $footerXml);
            $this->assertStringContainsString('Confidential', $footerXml);

            $mediaFiles = [];
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = (string) $archive->getNameIndex($index);
                if (str_starts_with($entry, 'word/media/')) {
                    $mediaFiles[] = $entry;
                }
            }
            $this->assertNotEmpty($mediaFiles, 'The DOCX archive did not include the template artwork.');
        } finally {
            $archive->close();
            if (is_file($docxPath)) {
                unlink($docxPath);
            }
        }

        $otherOrganizationId = $this->createOrganization('other-template-organization');
        [$otherTemplateId] = $this->createPublishedTemplate($otherOrganizationId);
        $this->get(route('templates.download', [$otherTemplateId, 'pdf']))
            ->assertNotFound();
    }

    public function test_super_admin_without_membership_can_generate_a_pdf_from_a_published_template(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $recipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);

        $response = $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $versionId,
                'sub_organization_id' => 'organization',
                'field_values' => ['recipient_name' => $recipientMembershipId],
            ]);

        $generatedLetter = DB::connection('letter')->table('generated_letters')->first();

        $this->assertNotNull($generatedLetter);
        $response->assertRedirect(route('generated-letters.download', $generatedLetter->id));
        $this->assertSame($recipientMembershipId, $generatedLetter->recipient_membership_id);
        $this->assertSame((string) $recipient->getAttribute('name'), $generatedLetter->recipient_name_snapshot);
        $this->assertSame($superAdmin->getAuthIdentifier(), $generatedLetter->created_by_user_id);
        Storage::disk('letter-private')->assertExists($generatedLetter->rendered_document_path);

        $this->get(route('generated-letters.download', $generatedLetter->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_recipient_must_be_an_active_member_of_the_current_organization(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        $inactiveRecipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($inactiveRecipient, $organizationId, status: 'inactive');
        $inactiveMembershipId = $this->membershipId($inactiveRecipient, $organizationId);
        $otherOrganizationId = $this->createOrganization('other-recipient-organization');
        $externalRecipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($externalRecipient, $otherOrganizationId);
        $externalMembershipId = $this->membershipId($externalRecipient, $otherOrganizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);

        $this->actingAs($requester)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('letter-requests.create', $templateId))
            ->assertOk()
            ->assertDontSee('value="'.$inactiveMembershipId.'"', false)
            ->assertDontSee('value="'.$externalMembershipId.'"', false);

        $this->from(route('letter-requests.create', $templateId))
            ->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $versionId,
                'sub_organization_id' => 'organization',
                'field_values' => ['recipient_name' => $inactiveMembershipId],
            ])
            ->assertRedirect(route('letter-requests.create', $templateId))
            ->assertSessionHasErrors('field_values.recipient_name');

        $this->post(route('letter-requests.store', $templateId), [
            'template_version_id' => $versionId,
            'sub_organization_id' => 'organization',
            'field_values' => ['recipient_name' => $externalMembershipId],
        ])
            ->assertRedirect(route('letter-requests.create', $templateId))
            ->assertSessionHasErrors('field_values.recipient_name');
        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());
    }

    public function test_only_published_template_versions_can_be_used_to_generate_letters(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $requester = User::factory()->create(['status' => 'active']);
        $this->giveMembership($requester, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        $draftVersionId = (string) Str::ulid();
        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => $draftVersionId,
            'organization_id' => $organizationId,
            'template_id' => $templateId,
            'version_no' => 2,
            'status' => 'draft',
            'fields' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Draft content</p>',
            'created_at' => now(),
        ]);

        $this->actingAs($requester)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post(route('letter-requests.store', $templateId), [
                'template_version_id' => $draftVersionId,
                'sub_organization_id' => 'organization',
                'field_values' => ['recipient_name' => 'Should not generate'],
            ])
            ->assertNotFound();

        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());
        $this->assertSame($versionId, DB::connection('letter')->table('letter_template_versions')
            ->where('status', 'published')
            ->value('id'));
    }

    public function test_template_authoring_sanitizes_html_and_publishes_only_defined_placeholders(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);
        $largeImageDataUri = $this->largePngDataUri(600_000);

        $templateBuilderResponse = $this->get('/templates/create');
        $templateBuilderResponse
            ->assertOk()
            ->assertSee('data-template-builder', false)
            ->assertSee('data-member-data-field-select', false)
            ->assertSee('data-request-field-options', false)
            ->assertSee('aria-label="Choose a field to insert or add"', false)
            ->assertSee('value="employee_no"', false)
            ->assertSee('Address line 1')
            ->assertSee('Address line 2')
            ->assertSee('Address line 3')
            ->assertSee('Last working date')
            ->assertSee('data-template-tab="header"', false)
            ->assertSee('data-template-tab="footer"', false)
            ->assertSee('data-template-tab="letterhead"', false)
            ->assertSee('data-letterhead-canvas', false)
            ->assertSee('Live preview')
            ->assertSee('Insert image')
            ->assertSee('data-template-paper-pages', false)
            ->assertSee('data-template-page-count', false)
            ->assertSee('data-template-font-family="header"', false)
            ->assertSee('data-template-font-family="body"', false)
            ->assertSee('data-template-font-family="footer"', false)
            ->assertSee('data-template-font-size="header"', false)
            ->assertSee('data-template-font-size="body"', false)
            ->assertSee('data-template-font-size="footer"', false)
            ->assertSee('name="letter_type_id"', false)
            ->assertSee('Choose a letter type')
            ->assertSee('value="Times New Roman" selected', false)
            ->assertSee('value="organization" selected', false)
            ->assertDontSee('<option value="all"', false)
            ->assertSee('data-template-align="left"', false)
            ->assertSee('data-template-align="center"', false)
            ->assertSee('data-template-align="right"', false)
            ->assertSee('data-template-align="justify"', false)
            ->assertSee('data-template-format="insertUnorderedList"', false)
            ->assertSee('data-template-format="insertOrderedList"', false)
            ->assertSee('data-template-format="indent"', false)
            ->assertSee('data-template-format="outdent"', false)
            ->assertSee('data-insert-template-table', false)
            ->assertSee('Insert table')
            ->assertDontSee('data-insert-aligned-details', false)
            ->assertDontSee('Insert aligned details')
            ->assertSee('Letter preview, page 1');
        $templateBuilderResponse->assertSee('data-insert-space-between', false)
            ->assertSee('Insert left/right row');
        $this->assertSame(3, substr_count($templateBuilderResponse->getContent(), 'data-insert-space-between'));
        $this->assertSame(4, substr_count($templateBuilderResponse->getContent(), 'data-member-data-field-select'));
        $this->assertSame(3, substr_count($templateBuilderResponse->getContent(), 'data-template-placeholder-select'));

        $this->post('/templates', [
            'title' => 'Employment confirmation',
            'description' => 'Confirmation letter',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => '',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'header_html' => '<div style="font-family:Times New Roman;font-size:10pt;line-height:13pt"><p style="text-align:center">Company details</p><img src="'.$this->tinyPngDataUri().'" alt="Company logo" style="width:80%"><img src="'.$largeImageDataUri.'" alt="Large company logo" style="width:60%"><script>alert(1)</script></div>',
            'body_html' => '<div style="font-family:Times New Roman;font-size:12pt;line-height:18.6pt"><p style="font-family:Malicious Font;text-align:right">Dear {{recipient_name}},</p><script>alert(1)</script></div>',
            'footer_html' => '<div style="font-family:Georgia;font-size:9pt;line-height:11.7pt"><p>Confidential document</p></div>',
        ])->assertRedirect(route('templates.index'));

        $template = LetterTemplate::query()->firstOrFail();
        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $template->getKey())
            ->first();
        $this->assertStringContainsString('<p style="text-align:right">Dear {{recipient_name}},</p>', $version->body_html);
        $this->assertStringContainsString('style="text-align:right"', $version->body_html);
        $this->assertStringContainsString('font-family:times new roman;font-size:12pt', $version->body_html);
        $this->assertStringContainsString('line-height:18.6pt', $version->body_html);
        $this->assertStringNotContainsString('font-family:malicious font', $version->body_html);
        $this->assertStringNotContainsString('<script', $version->body_html);
        $this->assertStringContainsString('style="text-align:center"', $version->header_html);
        $this->assertStringContainsString('font-family:times new roman;font-size:10pt', $version->header_html);
        $this->assertStringContainsString('data:image/png;base64,', $version->header_html);
        $this->assertStringContainsString($largeImageDataUri, $version->header_html);
        $this->assertStringContainsString('<p>Confidential document</p>', $version->footer_html);
        $this->assertStringContainsString('font-family:georgia;font-size:9pt', $version->footer_html);
        $this->assertStringNotContainsString('<script', $version->header_html);

        $this->post(route('templates.publish', $template->getKey()))
            ->assertRedirect(route('templates.index'));
        $this->assertDatabaseHas('letter_templates', [
            'id' => $template->getKey(),
            'status' => 'published',
        ], 'letter');
        $this->assertDatabaseHas('letter_template_versions', [
            'id' => $version->id,
            'status' => 'published',
        ], 'letter');

        $this->get(route('templates.edit', $template->getKey()))
            ->assertOk()
            ->assertSee('data-template-builder', false)
            ->assertSee('data-template-source="header"', false)
            ->assertSee('Company details');

        $this->post('/templates', [
            'title' => 'Invalid placeholder template',
            'description' => '',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => '',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Hello {{undefined_field}}</p>',
        ])->assertRedirect(route('templates.index'));
        $invalidTemplate = LetterTemplate::query()
            ->where('title', 'Invalid placeholder template')
            ->firstOrFail();
        $this->from(route('templates.edit', $invalidTemplate->getKey()))
            ->post(route('templates.publish', $invalidTemplate->getKey()))
            ->assertSessionHasErrors('body_html');
        $this->assertDatabaseHas('letter_templates', [
            'id' => $invalidTemplate->getKey(),
            'status' => 'draft',
        ], 'letter');
    }

    public function test_template_content_can_be_saved_from_database_staged_chunks(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);

        $uploadId = (string) Str::uuid();
        $bodyHtml = '<p>'.str_repeat('Chunked template content. ', 1600).'</p>';
        $chunks = str_split($bodyHtml, TemplateContentUploadStore::CHUNK_BYTES);
        foreach ($chunks as $index => $chunk) {
            $this->stageTemplateChunk($uploadId, $index, \count($chunks), 'text/html', $chunk)
                ->assertOk()
                ->assertJson(['stored' => true]);
        }

        $this->saveTemplateWithoutBody('POST', route('templates.store'), [
            'title' => 'Chunked template',
            'description' => '',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => '',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html_upload_id' => $uploadId,
        ])->assertOk()
            ->assertJsonPath('redirect', route('templates.index'));

        $template = LetterTemplate::query()->where('title', 'Chunked template')->firstOrFail();
        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $template->getKey())
            ->first();
        $this->assertStringContainsString($bodyHtml, $version->body_html);
        $this->assertSame(0, DB::connection('letter')->table('letter_template_upload_chunks')->count());

        $imageUploadId = (string) Str::uuid();
        $imageBytes = base64_decode(substr($this->tinyPngDataUri(), \strlen('data:image/png;base64,')), true);
        $this->assertIsString($imageBytes);
        $this->stageTemplateChunk($imageUploadId, 0, 1, 'image/png', $imageBytes)->assertOk();

        $webpUploadId = (string) Str::uuid();
        $webpBytes = $this->tinyWebpBytes();
        $this->stageTemplateChunk($webpUploadId, 0, 1, 'image/webp', $webpBytes)->assertOk();

        $imageHtml = '<p>Letter with uploaded images</p><img src="template-image-upload:'.$imageUploadId.'" alt="Logo"><img src="template-image-upload:'.$webpUploadId.'" alt="WebP logo">';
        $htmlUploadId = (string) Str::uuid();
        $this->stageTemplateChunk($htmlUploadId, 0, 1, 'text/html', $imageHtml)->assertOk();

        $this->saveTemplateWithoutBody('PUT', route('templates.update', $template->getKey()), [
            'title' => 'Chunked template with image',
            'description' => '',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => '',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html_upload_id' => $htmlUploadId,
        ])->assertOk()
            ->assertJsonPath('redirect', route('templates.edit', $template->getKey()));

        $updatedVersion = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $template->getKey())
            ->first();
        $this->assertStringContainsString('data:image/png;base64,', $updatedVersion->body_html);
        $this->assertStringContainsString('data:image/webp;base64,', $updatedVersion->body_html);
        $this->assertSame(0, DB::connection('letter')->table('letter_template_upload_chunks')->count());
    }

    public function test_template_upload_chunks_cannot_be_reused_from_another_organization(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $firstOrganizationId = $this->createOrganization();
        $secondOrganizationId = $this->createOrganization();
        $this->giveMembership($hr, $firstOrganizationId, role: 'hr');
        $this->giveMembership($hr, $secondOrganizationId, role: 'hr');
        $uploadId = (string) Str::uuid();

        $this->actingAs($hr)->withSession(['letter.organization_id' => $firstOrganizationId]);
        $this->stageTemplateChunk($uploadId, 0, 1, 'text/html', '<p>Private staged content</p>')
            ->assertOk();

        $this->withSession(['letter.organization_id' => $secondOrganizationId])
            ->stageTemplateChunk($uploadId, 0, 1, 'text/html', '<p>Cross-organization overwrite</p>')
            ->assertForbidden();

        $this->assertDatabaseHas('letter_template_upload_chunks', [
            'upload_id' => $uploadId,
            'organization_id' => $firstOrganizationId,
        ], 'letter');
    }

    public function test_header_and_footer_artwork_is_wide_and_edits_fork_published_versions(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);

        [$templateId, $publishedVersionId] = $this->createPublishedTemplate($organizationId);
        $wideArtwork = $this->pngDataUri('', 2480, 1);
        $headerHtml = '<img src="'.$wideArtwork.'" alt="Header artwork" data-template-artwork="header">';
        $footerHtml = '<img src="'.$wideArtwork.'" alt="Footer artwork" data-template-artwork="footer">';
        $this->put(route('templates.update', $templateId), [
            'title' => 'Updated letterhead',
            'description' => '',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => '',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'header_html' => $headerHtml,
            'body_html' => '<p>Updated letter body</p>',
            'footer_html' => $footerHtml,
        ])->assertRedirect(route('templates.edit', $templateId));

        $versions = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $templateId)
            ->orderBy('version_no')
            ->get();
        $this->assertCount(2, $versions);
        $this->assertSame('published', $versions[0]->status);
        $this->assertSame($publishedVersionId, $versions[0]->id);
        $this->assertStringNotContainsString('data-template-artwork', $versions[0]->header_html);
        $this->assertSame(2, (int) $versions[1]->version_no);
        $this->assertSame('draft', $versions[1]->status);
        $this->assertStringContainsString('data-template-artwork="header"', $versions[1]->header_html);
        $this->assertStringContainsString('data-template-artwork="footer"', $versions[1]->footer_html);
        $imageBytes = base64_decode(substr($wideArtwork, \strlen('data:image/png;base64,')), true);
        $imageInfo = \is_string($imageBytes) ? getimagesizefromstring($imageBytes) : false;
        $this->assertIsArray($imageInfo);
        $this->assertSame(2480, $imageInfo[0]);
    }

    public function test_template_tag_suggestions_are_scoped_to_the_active_organization(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization('other-letter-test-organization');
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);

        [$templateId] = $this->createPublishedTemplate($organizationId);
        $template = LetterTemplate::query()->findOrFail($templateId);
        $template->update(['tag' => 'Onboarding']);

        LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Employee relations template',
            'description' => null,
            'category' => 'relations',
            'tag' => 'Employee relations',
            'status' => 'draft',
            'created_by_user_id' => $hr->getAuthIdentifier(),
            'updated_by_user_id' => null,
        ]);
        LetterTemplate::query()->create([
            'organization_id' => $otherOrganizationId,
            'title' => 'Other organization template',
            'description' => null,
            'category' => 'general',
            'tag' => 'Private tag',
            'status' => 'draft',
            'created_by_user_id' => null,
            'updated_by_user_id' => null,
        ]);

        $this->get(route('templates.create'))
            ->assertOk()
            ->assertSee('id="template-tag"', false)
            ->assertSee('role="listbox"', false)
            ->assertSee('data-template-tag-option', false)
            ->assertDontSee('<select class="form-input" id="template-tag-choice"', false)
            ->assertSee('Employee relations')
            ->assertSee('Onboarding')
            ->assertDontSee('Private tag');

        $this->get(route('templates.edit', $templateId))
            ->assertOk()
            ->assertSee('id="template-tag"', false)
            ->assertSee('role="listbox"', false)
            ->assertSee('data-template-tag-option', false)
            ->assertDontSee('<select class="form-input" id="template-tag-choice"', false)
            ->assertSee('Employee relations')
            ->assertSee('Onboarding')
            ->assertDontSee('Private tag');
    }

    public function test_administration_reads_members_from_the_shared_active_organization(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $subOrganizationId = $this->createSubOrganization($organizationId, 'Filter Subsidiary');
        $this->giveMembership($hr, $organizationId, role: 'hr');

        $organizationMember = User::factory()->create(['status' => 'active', 'name' => 'Shared organization member']);
        $this->giveMembership($organizationMember, $organizationId);

        $subsidiaryMember = User::factory()->create(['status' => 'active', 'name' => 'Subsidiary member']);
        $this->giveMembership($subsidiaryMember, $organizationId);
        DB::connection('core')->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $subsidiaryMember->getAuthIdentifier())
            ->update(['sub_organization_id' => $subOrganizationId]);

        $otherOrganizationMember = User::factory()->create(['status' => 'active', 'name' => 'Different organization member']);
        $this->giveMembership($otherOrganizationMember, $otherOrganizationId);

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/administration/members')
            ->assertOk()
            ->assertSee('Shared organization member')
            ->assertSee('Subsidiary member')
            ->assertSee('name="placement"', false)
            ->assertSee('All organizations')
            ->assertDontSee('Different organization member');

        $this->get('/administration/members?search=Shared&role=employee&status=active')
            ->assertOk()
            ->assertSee('Shared organization member')
            ->assertDontSee('Different organization member');

        $this->get('/administration/members?placement=organization')
            ->assertOk()
            ->assertSee('Shared organization member')
            ->assertDontSee('Subsidiary member')
            ->assertDontSee('Different organization member');

        $this->get('/administration/members?placement='.$subOrganizationId)
            ->assertOk()
            ->assertSee('Subsidiary member')
            ->assertDontSee('Shared organization member')
            ->assertDontSee('Different organization member');

        $this->get('/administration/access')
            ->assertOk()
            ->assertSee('Roles & permissions')
            ->assertSee('Shared roles provide the defaults; overrides below apply only to Syazna Letter.')
            ->assertSee('Active members')
            ->assertSee('Manage organization members')
            ->assertDontSee('Workspace');
        $this->get('/administration/workspace')->assertNotFound();
    }

    public function test_internal_members_keep_full_access_despite_role_permission_overrides(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($admin, $organizationId, role: 'admin');

        $member = User::factory()->create(['status' => 'active', 'name' => 'Individual permission member']);
        $this->giveMembership($member, $organizationId, role: 'employee');
        $membershipId = $this->membershipId($member, $organizationId);

        $otherOrganizationId = $this->createOrganization('letter-other-test-organization');
        $otherMember = User::factory()->create(['status' => 'active']);
        $this->giveMembership($otherMember, $otherOrganizationId);
        $otherMembershipId = $this->membershipId($otherMember, $otherOrganizationId);

        $permissionSelections = array_fill_keys([
            'letter.templates.view',
            'letter.templates.manage',
            'letter.members.view',
            'letter.departments.manage',
            'letter.generated-letters.view',
            'letter.activity.view',
        ], 'inherit');

        $this->actingAs($admin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('admin.access'))
            ->assertOk()
            ->assertSee('Individual member permissions')
            ->assertSee('Individual permission member');

        $this->from(route('admin.access'))
            ->put(route('admin.access.member-permissions.update', $otherMembershipId), [
                'permissions' => $permissionSelections,
            ])
            ->assertNotFound();

        $this->from(route('admin.access'))
            ->put(route('admin.access.member-permissions.update', $membershipId), [
                'permissions' => $permissionSelections + ['letter.access.manage' => 'allow'],
            ])
            ->assertRedirect(route('admin.access'))
            ->assertSessionHasErrors('permissions');

        $permissionSelections['letter.templates.view'] = 'deny';
        $permissionSelections['letter.activity.view'] = 'allow';
        $this->put(route('admin.access.member-permissions.update', $membershipId), [
            'permissions' => $permissionSelections,
        ])->assertRedirect(route('admin.access'));

        $this->assertDatabaseHas('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.templates.view',
            'allowed' => false,
        ], 'letter');
        $this->assertDatabaseHas('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.activity.view',
            'allowed' => true,
        ], 'letter');
        $this->assertDatabaseMissing('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.templates.manage',
        ], 'letter');

        $this->actingAs($member)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('admin.activity'))
            ->assertOk();
        $this->get(route('templates.index'))->assertOk();

        $permissionSelections['letter.templates.view'] = 'inherit';
        $permissionSelections['letter.activity.view'] = 'inherit';
        $this->actingAs($admin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->put(route('admin.access.member-permissions.update', $membershipId), [
                'permissions' => $permissionSelections,
            ])
            ->assertRedirect(route('admin.access'));

        $this->actingAs($member)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('admin.activity'))
            ->assertOk();
        $this->get(route('templates.index'))->assertOk();
        $this->assertDatabaseMissing('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.templates.view',
        ], 'letter');
        $this->assertDatabaseMissing('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.activity.view',
        ], 'letter');
    }

    public function test_global_super_admin_keeps_all_letter_permissions_and_cannot_be_overridden(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
            'name' => 'Global Super Admin',
        ]);
        $organizationId = $this->createOrganization();
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $membershipId = $this->membershipId($superAdmin, $organizationId);
        $now = now();
        $deniedPermissions = [
            'letter.templates.view',
            'letter.departments.manage',
            'letter.activity.view',
        ];
        DB::connection('letter')->table('letter_member_permission_overrides')->insert(
            array_map(fn (string $permission): array => [
                'id' => (string) Str::ulid(),
                'organization_id' => $organizationId,
                'membership_id' => $membershipId,
                'permission' => $permission,
                'allowed' => false,
                'updated_by_user_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $deniedPermissions),
        );

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('admin.access'))
            ->assertOk()
            ->assertSee('Global super-administrators always retain all Letter permissions.')
            ->assertDontSee('<td><strong>Super administrator</strong></td>', false)
            ->assertDontSee('<th>Organizations</th>', false)
            ->assertDontSee('name="permission_editor_membership" value="'.$membershipId.'"', false);

        $this->get(route('admin.departments.index'))->assertOk();
        $this->get(route('admin.activity'))->assertOk();
        $this->put(route('admin.access.member-permissions.update', $membershipId), [
            'permissions' => array_fill_keys($deniedPermissions, 'deny'),
        ])->assertNotFound();

        $this->assertDatabaseHas('letter_member_permission_overrides', [
            'organization_id' => $organizationId,
            'membership_id' => $membershipId,
            'permission' => 'letter.departments.manage',
            'allowed' => false,
        ], 'letter');
    }

    public function test_activity_log_shows_actor_template_recipient_and_audit_references_without_field_values(): void
    {
        $admin = User::factory()->create(['status' => 'active', 'name' => 'Audit Actor']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($admin, $organizationId, role: 'admin');

        $recipient = User::factory()->create(['status' => 'active', 'name' => 'Jordan Recipient']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);
        [$templateId, $versionId] = $this->createPublishedTemplate($organizationId);
        $generatedLetterId = (string) Str::ulid();
        $now = now();

        DB::connection('letter')->table('generated_letters')->insert([
            'id' => $generatedLetterId,
            'organization_id' => $organizationId,
            'request_id' => null,
            'template_id' => $templateId,
            'template_version_id' => $versionId,
            'recipient_membership_id' => $recipientMembershipId,
            'created_by_user_id' => $admin->getAuthIdentifier(),
            'recipient_name_snapshot' => $recipient->name,
            'recipient_snapshot' => null,
            'field_values' => json_encode(['private_value' => 'do-not-show'], JSON_THROW_ON_ERROR),
            'output_format' => 'pdf',
            'rendered_document_path' => null,
            'document_sha256' => null,
            'generated_at' => $now,
            'created_at' => $now,
        ]);

        $audit = AuditLog::query()->create([
            'organization_id' => $organizationId,
            'actor_user_id' => $admin->getAuthIdentifier(),
            'action' => 'generated_letter.created',
            'subject_type' => 'generated_letter',
            'subject_id' => $generatedLetterId,
            'changes' => [
                'template_id' => $templateId,
                'template_version_id' => $versionId,
                'template_title' => 'Test letter',
                'version_no' => 1,
                'recipient_membership_id' => $recipientMembershipId,
                'recipient_name' => $recipient->name,
                'output_format' => 'pdf',
            ],
            'ip_address' => '192.0.2.14',
            'created_at' => $now,
        ]);

        $this->actingAs($admin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get(route('admin.activity'))
            ->assertOk()
            ->assertSee('Audit Actor')
            ->assertSee($admin->email)
            ->assertSee('Test letter')
            ->assertSee('Jordan Recipient')
            ->assertSee('PDF')
            ->assertDontSee('IP address')
            ->assertDontSee('192.0.2.14')
            ->assertDontSee('class="activity-details"', false)
            ->assertDontSee('<pre>', false)
            ->assertSee($audit->getKey())
            ->assertSee($generatedLetterId)
            ->assertDontSee('do-not-show');
        $this->assertSame('192.0.2.14', $audit->ip_address);
    }

    public function test_member_management_saves_the_shared_core_profile_and_membership_details(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');

        $subOrganizationId = (string) Str::ulid();
        DB::connection('core')->table('sub_organizations')->insert([
            'id' => $subOrganizationId,
            'organization_id' => $organizationId,
            'name' => 'Letter Subsidiary',
            'slug' => 'letter-subsidiary',
            'status' => 'inactive',
            'plan' => 'outsourcing',
            'default_locale' => 'en',
            'require_2fa_for_admin_hr' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $departmentId = (string) Str::ulid();
        DB::connection('core')->table('departments')->insert([
            'id' => $departmentId,
            'organization_id' => $organizationId,
            'sub_organization_id' => $subOrganizationId,
            'scope_id' => $subOrganizationId,
            'name' => 'Letter Operations',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $jobTitleId = (string) Str::ulid();
        DB::connection('core')->table('job_titles')->insert([
            'id' => $jobTitleId,
            'organization_id' => $organizationId,
            'sub_organization_id' => $subOrganizationId,
            'scope_id' => $subOrganizationId,
            'name' => 'Letter Specialist',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $supervisor = User::factory()->create(['status' => 'active', 'name' => 'Letter Supervisor']);
        $manager = User::factory()->create(['status' => 'active', 'name' => 'Letter Manager']);
        $this->giveMembership($supervisor, $organizationId, role: 'supervisor');
        $this->giveMembership($manager, $organizationId, role: 'manager');
        $supervisorMembershipId = DB::connection('core')->table('memberships')
            ->where('user_id', $supervisor->id)
            ->value('id');
        $managerMembershipId = DB::connection('core')->table('memberships')
            ->where('user_id', $manager->id)
            ->value('id');

        $account = User::factory()->create(['status' => 'active', 'name' => 'Original Core Name']);
        $this->giveMembership($account, $organizationId);
        $membership = DB::connection('core')->table('memberships')
            ->where('user_id', $account->id)
            ->where('organization_id', $organizationId)
            ->first();
        DB::connection('core')->table('memberships')
            ->where('id', $membership->id)
            ->update(['home_address' => 'Shared Legacy Address']);
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);

        $this->put('/administration/members/'.$membership->id, [
            'name' => 'Updated Core Name',
            'role' => 'employee',
            'status' => 'active',
            'employee_no' => 'EMP-LETTER-01',
            'job_title_id' => $jobTitleId,
            'sub_organization_id' => $subOrganizationId,
            'department_id' => $departmentId,
            'join_date' => '2025-01-02',
            'probation_end_date' => '2025-04-02',
            'supervisor_membership_id' => $supervisorMembershipId,
            'manager_membership_id' => $managerMembershipId,
            'is_executive' => '0',
            'gender' => 'female',
            'marital_status' => 'married',
            'identification_type' => 'ic',
            'identification_number' => 'PRIVATE-ID-LETTER',
            'home_address' => 'Ignored Legacy Address Update',
            'address_line_1' => 'Private Letter Address',
            'address_line_2' => 'First new address line',
            'phone_number' => '0123456789',
        ])->assertRedirectToRoute('admin.members');

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'name' => 'Updated Core Name',
        ], 'core');
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'role' => 'employee',
            'status' => 'active',
            'employee_no' => 'EMP-LETTER-01',
            'job_title_id' => $jobTitleId,
            'job_title' => 'Letter Specialist',
            'sub_organization_id' => $subOrganizationId,
            'department_id' => $departmentId,
            'join_date' => '2025-01-02',
            'probation_end_date' => '2025-04-02',
            'supervisor_membership_id' => $supervisorMembershipId,
            'manager_membership_id' => $managerMembershipId,
            'gender' => 'female',
            'marital_status' => 'married',
            'identification_type' => 'ic',
            'identification_number' => 'PRIVATE-ID-LETTER',
            'home_address' => 'Shared Legacy Address',
            'address_line_1' => 'Private Letter Address',
            'address_line_2' => 'First new address line',
            'address_line_3' => null,
            'phone_number' => '0123456789',
        ], 'core');

        $updatePayload = [
            'name' => 'Final Core Name',
            'role' => 'manager',
            'employee_no' => 'EMP-LETTER-02',
            'job_title_id' => '',
            'sub_organization_id' => $subOrganizationId,
            'department_id' => $departmentId,
            'join_date' => '2025-02-01',
            'probation_end_date' => '2025-05-01',
            'supervisor_membership_id' => $supervisorMembershipId,
            'manager_membership_id' => $managerMembershipId,
            'is_executive' => '1',
            'gender' => 'male',
            'marital_status' => 'single',
            'identification_type' => 'passport',
            'identification_number' => 'PRIVATE-PASSPORT-LETTER',
            'home_address' => 'Ignored Legacy Address Update',
            'address_line_1' => 'Updated Private Address',
            'address_line_2' => '',
            'address_line_3' => '',
            'phone_number' => '0198765432',
        ];

        $this->put('/administration/members/'.$membership->id, array_merge($updatePayload, [
            'status' => 'active',
            'address_line_1' => '',
            'address_line_2' => 'Address without line one',
        ]))->assertSessionHasErrors('address_line_1');

        $this->put('/administration/members/'.$membership->id, $updatePayload + [
            'status' => 'active',
            'job_title' => 'Custom Letter Manager',
        ])->assertSessionHasErrors('job_title');

        $this->put('/administration/members/'.$membership->id, $updatePayload + ['status' => 'inactive'])
            ->assertRedirectToRoute('admin.members');
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'status' => 'inactive',
        ], 'core');

        $this->put('/administration/members/'.$membership->id, $updatePayload + ['status' => 'active'])
            ->assertRedirectToRoute('admin.members');

        $this->assertDatabaseHas('users', [
            'id' => $account->id,
            'name' => 'Final Core Name',
        ], 'core');
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'role' => 'manager',
            'status' => 'active',
            'employee_no' => 'EMP-LETTER-02',
            'job_title_id' => null,
            'job_title' => null,
            'gender' => 'male',
            'marital_status' => 'single',
            'identification_type' => 'passport',
            'identification_number' => 'PRIVATE-PASSPORT-LETTER',
            'home_address' => 'Shared Legacy Address',
            'address_line_1' => 'Updated Private Address',
            'address_line_2' => null,
            'address_line_3' => null,
            'phone_number' => '0198765432',
        ], 'core');

        $updateWithoutAddressLines = $updatePayload + ['status' => 'active'];
        unset(
            $updateWithoutAddressLines['address_line_1'],
            $updateWithoutAddressLines['address_line_2'],
            $updateWithoutAddressLines['address_line_3'],
        );
        $this->put('/administration/members/'.$membership->id, $updateWithoutAddressLines)
            ->assertRedirectToRoute('admin.members');
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'address_line_1' => 'Updated Private Address',
        ], 'core');

        $this->get('/administration/members?drawer=edit&membership='.$membership->id)
            ->assertOk()
            ->assertSee('data-open="true"', false)
            ->assertSee('Final Core Name')
            ->assertSee('PRIVATE-PASSPORT-LETTER')
            ->assertSee('readonly aria-readonly="true"', false)
            ->assertSee('value="Updated Private Address"', false);

        $auditPayloads = DB::connection('letter')->table('audit_logs')->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString('PRIVATE-ID-LETTER', $auditPayloads);
        $this->assertStringNotContainsString('PRIVATE-PASSPORT-LETTER', $auditPayloads);
        $this->assertStringNotContainsString('Private Letter Address', $auditPayloads);
    }

    public function test_department_create_and_edit_forms_open_as_panels_over_the_directory(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($admin, $organizationId, role: 'admin');
        $departmentId = (string) Str::ulid();
        DB::connection('core')->table('departments')->insert([
            'id' => $departmentId,
            'organization_id' => $organizationId,
            'sub_organization_id' => null,
            'scope_id' => $organizationId,
            'name' => 'People Operations',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/administration/departments?drawer=edit&department='.$departmentId)
            ->assertOk()
            ->assertSee('data-open="true"', false)
            ->assertSee('People Operations')
            ->assertSee('Add department');

        $this->get('/administration/departments?drawer=create')
            ->assertOk()
            ->assertSee('data-open="true"', false)
            ->assertSee('Create department');
    }

    public function test_super_admin_can_create_an_organization_from_the_slide_over_form(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization();
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/syazna/organizations?drawer=create')
            ->assertOk()
            ->assertSee('data-open="true"', false)
            ->assertSee('Add organization');

        $this->post('/syazna/organizations', [
            'name' => 'New Letter Customer',
            'slug' => 'new-letter-customer',
            'state_codes' => ['SGR'],
            'industry' => 'Services',
            'plan' => 'outsourcing',
            'status' => 'active',
            'require_2fa_for_admin_hr' => '1',
        ])
            ->assertRedirectToRoute('syazna.organizations.index');

        $created = DB::connection('core')->table('organizations')
            ->where('slug', 'new-letter-customer')
            ->first();
        $this->assertNotNull($created);
        $this->assertDatabaseHas('organization_states', [
            'organization_id' => $created->id,
            'state_code' => 'SGR',
        ], 'core');
    }

    public function test_super_admin_can_filter_organizations_by_reference_code_status_industry_and_plan(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization('reference-parent');
        $otherOrganizationId = $this->createOrganization('inactive-services');
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        DB::connection('core')->table('organizations')->where('id', $organizationId)->update([
            'name' => 'Reference Parent',
            'industry' => 'Education',
            'plan' => 'standalone',
        ]);
        DB::connection('core')->table('organizations')->where('id', $otherOrganizationId)->update([
            'name' => 'Inactive Services',
            'industry' => 'Services',
            'status' => 'inactive',
            'plan' => 'outsourcing',
        ]);

        $matchingSubsidiaryId = $this->createSubOrganization($otherOrganizationId, 'Matching Branch');
        $this->createSubOrganization($otherOrganizationId, 'Unrelated Branch');
        $entityCodes = app(LetterEntityCodeResolver::class)->allCodes();
        $organizationCode = $entityCodes['organization:'.$organizationId];
        $matchingSubsidiaryCode = $entityCodes['sub_organization:'.$matchingSubsidiaryId];

        $this->actingAs($superAdmin)->withSession(['letter.organization_id' => $organizationId]);

        $organizationSearchHtml = $this->get('/syazna/organizations?'.http_build_query([
            'search' => $organizationCode,
        ]))
            ->assertOk()
            ->getContent();
        $this->assertSame(1, substr_count($organizationSearchHtml, 'class="organization-management-card"'));
        $this->assertStringContainsString($organizationCode, $organizationSearchHtml);

        $subsidiarySearchHtml = $this->get('/syazna/organizations?'.http_build_query([
            'search' => $matchingSubsidiaryCode,
        ]))
            ->assertOk()
            ->assertSee('Matching Branch')
            ->getContent();
        $this->assertSame(1, substr_count($subsidiarySearchHtml, 'class="organization-management-card"'));
        $this->assertSame(1, substr_count($subsidiarySearchHtml, 'class="subsidiary-management-row"'));
        $this->assertStringContainsString($matchingSubsidiaryCode, $subsidiarySearchHtml);

        $this->get('/syazna/organizations?'.http_build_query([
            'status' => 'inactive',
            'industry' => 'Services',
            'plan' => 'outsourcing',
        ]))
            ->assertOk()
            ->assertSee('Inactive Services')
            ->assertSee('Filtered results')
            ->assertDontSee('No organizations match these filters');

        $this->get('/syazna/organizations?'.http_build_query([
            'status' => 'active',
            'industry' => 'Services',
            'plan' => 'outsourcing',
        ]))
            ->assertOk()
            ->assertSee('No organizations match these filters')
            ->assertSee('Reset filters');
    }

    public function test_super_admin_can_update_organization_profile_status_and_multiple_states(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization();
        $anotherOrganizationId = $this->createOrganization();
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $this->giveMembership($superAdmin, $anotherOrganizationId, role: 'employee');

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $anotherOrganizationId])
            ->put('/syazna/organizations/'.$organizationId, [
                'name' => 'Updated Shared Organization',
                'slug' => 'updated-shared-organization',
                'industry' => 'Education',
                'status' => 'inactive',
                'state_codes' => ['SGR', 'KUL'],
                'plan' => 'standalone',
                'require_2fa_for_admin_hr' => '0',
            ])
            ->assertRedirectToRoute('syazna.organizations.index');

        $this->assertDatabaseHas('organizations', [
            'id' => $organizationId,
            'name' => 'Updated Shared Organization',
            'slug' => 'updated-shared-organization',
            'status' => 'inactive',
            'plan' => 'standalone',
            'require_2fa_for_admin_hr' => 0,
            'state_code' => 'SGR',
        ], 'core');
        $this->get('/syazna/organizations')->assertOk();
        $this->assertDatabaseHas('organization_states', [
            'organization_id' => $organizationId,
            'state_code' => 'KUL',
        ], 'core');

        $this->patch('/syazna/organizations/'.$organizationId.'/status')
            ->assertRedirectToRoute('syazna.organizations.index');
        $this->assertDatabaseHas('organizations', [
            'id' => $organizationId,
            'status' => 'active',
        ], 'core');
    }

    public function test_super_admin_can_create_edit_and_toggle_a_subsidiary_with_inherited_settings(): void
    {
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $organizationId = $this->createOrganization();
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        DB::connection('core')->table('organizations')->where('id', $organizationId)->update([
            'plan' => 'standalone',
            'default_locale' => 'ms',
        ]);

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post('/syazna/organizations/'.$organizationId.'/subsidiaries', [
                'sub_name' => 'North Division',
                'sub_slug' => 'north-division',
                'sub_industry' => 'Services',
                'sub_status' => 'inactive',
                'sub_state_codes' => ['SGR', 'KUL'],
                'sub_require_2fa_for_admin_hr' => '1',
            ])
            ->assertRedirectToRoute('syazna.organizations.index');

        $subsidiary = DB::connection('core')->table('sub_organizations')
            ->where('organization_id', $organizationId)
            ->where('slug', 'north-division')
            ->firstOrFail();
        $this->assertSame('standalone', $subsidiary->plan);
        $this->assertSame('ms', $subsidiary->default_locale);
        $this->assertDatabaseHas('sub_organization_states', [
            'sub_organization_id' => $subsidiary->id,
            'state_code' => 'KUL',
        ], 'core');

        DB::connection('core')->table('organizations')->where('id', $organizationId)->update([
            'plan' => 'outsourcing',
            'default_locale' => 'en',
        ]);
        $this->put('/syazna/organizations/'.$organizationId.'/subsidiaries/'.$subsidiary->id, [
            'sub_name' => 'North Division Updated',
            'sub_slug' => 'north-division-updated',
            'sub_industry' => 'Technology',
            'sub_status' => 'active',
            'sub_state_codes' => ['KUL'],
            'sub_require_2fa_for_admin_hr' => '0',
        ])->assertRedirectToRoute('syazna.organizations.index');

        $updated = DB::connection('core')->table('sub_organizations')->where('id', $subsidiary->id)->firstOrFail();
        $this->assertSame('North Division Updated', $updated->name);
        $this->assertSame('outsourcing', $updated->plan);
        $this->assertSame('en', $updated->default_locale);
        $this->assertSame(0, (int) $updated->require_2fa_for_admin_hr);
        $this->assertSame(['KUL'], DB::connection('core')->table('sub_organization_states')
            ->where('sub_organization_id', $subsidiary->id)
            ->pluck('state_code')
            ->all());

        $this->patch('/syazna/organizations/'.$organizationId.'/subsidiaries/'.$subsidiary->id.'/status')
            ->assertRedirectToRoute('syazna.organizations.index');
        $this->assertDatabaseHas('sub_organizations', [
            'id' => $subsidiary->id,
            'status' => 'inactive',
        ], 'core');
    }

    public function test_internal_members_can_create_admin_memberships_and_update_roles(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $subsidiaryId = $this->createSubOrganization($organizationId, 'Member subsidiary');
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $member = User::factory()->create([
            'status' => 'active',
            'email' => 'existing.member@example.test',
        ]);
        $this->giveMembership($member, $organizationId);
        $membershipId = DB::connection('core')->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $member->getAuthIdentifier())
            ->value('id');

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/administration/members?drawer=add')
            ->assertOk()
            ->assertSee('data-open="true"', false)
            ->assertSee('Add user')
            ->assertSee('Syazna account email')
            ->assertSee('data-wizard-step="4"', false)
            ->assertSee('Reporting lines')
            ->assertSee('Main organization: Letter Test Organization')
            ->assertSee('Member subsidiary');

        $newMember = User::factory()->create([
            'status' => 'active',
            'email' => 'new.member@example.test',
        ]);
        $joinDate = now()->toDateString();
        $this->from('/administration/members?drawer=add')
            ->post('/administration/members', [
                'email' => $newMember->email,
                'name' => 'New Member Profile',
                'role' => 'manager',
                'status' => 'active',
                'gender' => 'female',
                'phone_number' => '0123456789',
                'address_line_1' => 'New Member Address',
                'address_line_2' => 'New Member Address Line 2',
                'employee_no' => 'EMP-100',
                'sub_organization_id' => $subsidiaryId,
                'join_date' => $joinDate,
            ])
            ->assertRedirectToRoute('admin.members');
        $this->assertDatabaseHas('users', [
            'id' => $newMember->getAuthIdentifier(),
            'name' => 'New Member Profile',
        ], 'core');
        $this->assertDatabaseHas('memberships', [
            'organization_id' => $organizationId,
            'user_id' => $newMember->getAuthIdentifier(),
            'role' => 'manager',
            'status' => 'active',
            'gender' => 'female',
            'phone_number' => '0123456789',
            'employee_no' => 'EMP-100',
            'sub_organization_id' => $subsidiaryId,
            'join_date' => $joinDate,
            'address_line_1' => 'New Member Address',
            'address_line_2' => 'New Member Address Line 2',
            'address_line_3' => null,
        ], 'core');
        $this->get('/administration/members')
            ->assertOk()
            ->assertSee('Member subsidiary')
            ->assertSee('Main organization: Letter Test Organization');

        $this->from('/administration/members?drawer=add')
            ->followingRedirects()
            ->post('/administration/members', [
                'email' => $newMember->email,
                'name' => 'New Member Profile',
                'role' => 'employee',
                'status' => 'active',
                'join_date' => $joinDate,
            ])
            ->assertOk()
            ->assertSee('data-initial-step="1"', false)
            ->assertSee('This user is already a member of this organization.');

        $anotherMember = User::factory()->create(['status' => 'active']);
        $this->from('/administration/members?drawer=add')
            ->post('/administration/members', [
                'email' => $anotherMember->email,
                'name' => $anotherMember->name,
                'role' => 'admin',
                'status' => 'active',
                'join_date' => $joinDate,
            ])
            ->assertRedirectToRoute('admin.members');

        $this->assertDatabaseHas('memberships', [
            'user_id' => $anotherMember->getAuthIdentifier(),
            'organization_id' => $organizationId,
            'role' => 'admin',
        ], 'core');
        $this->assertDatabaseCount('memberships', 4, 'core');

        $updatePayload = [
            'name' => $member->name,
            'role' => 'manager',
            'status' => 'active',
            'sub_organization_id' => $subsidiaryId,
            'join_date' => now()->toDateString(),
        ];
        $this->put('/administration/members/'.$membershipId, $updatePayload)
            ->assertRedirectToRoute('admin.members');
        $this->assertDatabaseHas('memberships', [
            'id' => $membershipId,
            'organization_id' => $organizationId,
            'role' => 'manager',
            'sub_organization_id' => $subsidiaryId,
        ], 'core');

        $this->put('/administration/members/'.$membershipId, array_merge($updatePayload, ['role' => 'admin']))
            ->assertRedirectToRoute('admin.members');
        $this->assertDatabaseHas('memberships', [
            'id' => $membershipId,
            'role' => 'admin',
        ], 'core');
    }

    public function test_member_editor_is_staged_and_reopens_the_step_with_validation_errors(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $account = User::factory()->create(['status' => 'active']);
        $this->giveMembership($account, $organizationId);
        $membershipId = DB::connection('core')->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $account->getAuthIdentifier())
            ->value('id');

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/administration/members?drawer=edit&membership='.$membershipId)
            ->assertOk()
            ->assertSee('data-setup-wizard', false)
            ->assertSee('data-initial-step="1"', false)
            ->assertSee('data-wizard-step="1"', false)
            ->assertSee('data-wizard-step="2" hidden', false)
            ->assertSee('data-wizard-step="3" hidden', false)
            ->assertSee('data-wizard-step="4" hidden', false)
            ->assertSee('data-wizard-next', false)
            ->assertSee('data-wizard-prev', false)
            ->assertSee('data-wizard-submit', false)
            ->assertSee('id="member-status" name="status" required', false)
            ->assertDontSee('id="member-status" name="status" required disabled', false)
            ->assertSee('Organization placement')
            ->assertSee('Employment details')
            ->assertSee('Not assigned')
            ->assertDontSee('Custom job title')
            ->assertSee('Save member')
            ->assertDontSee('Add member');

        $this->from('/administration/members?drawer=edit&membership='.$membershipId)
            ->followingRedirects()
            ->put('/administration/members/'.$membershipId, [
                'name' => $account->name,
                'role' => 'employee',
                'status' => 'active',
                'join_date' => now()->toDateString(),
                'gender' => 'not-a-valid-gender',
            ])
            ->assertOk()
            ->assertSee('data-initial-step="2"', false);
    }

    public function test_dashboard_metrics_are_limited_to_the_active_organization(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId);

        $inactiveUser = User::factory()->create(['status' => 'active']);
        $this->giveMembership($inactiveUser, $organizationId, status: 'inactive');

        LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Draft offer',
            'category' => 'employment',
            'status' => 'draft',
        ]);
        $publishedTemplate = LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Published guide',
            'category' => 'general',
            'status' => 'published',
        ]);
        LetterTemplate::query()->create([
            'organization_id' => $otherOrganizationId,
            'title' => 'Other organization template',
            'category' => 'general',
            'status' => 'published',
        ]);

        $templateVersionId = (string) Str::ulid();
        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => $templateVersionId,
            'organization_id' => $organizationId,
            'template_id' => $publishedTemplate->getKey(),
            'version_no' => 1,
            'status' => 'published',
            'fields' => json_encode([], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Dashboard recent-letter test</p>',
            'created_at' => now(),
            'published_at' => now(),
        ]);
        $myLetterId = (string) Str::ulid();
        $otherLetterId = (string) Str::ulid();
        DB::connection('letter')->table('generated_letters')->insert([
            [
                'id' => $myLetterId,
                'organization_id' => $organizationId,
                'template_id' => $publishedTemplate->getKey(),
                'template_version_id' => $templateVersionId,
                'created_by_user_id' => $user->getAuthIdentifier(),
                'recipient_name_snapshot' => 'My recent recipient',
                'field_values' => '{}',
                'output_format' => 'pdf',
                'rendered_document_path' => 'generated-letters/my-recent-letter.pdf',
                'generated_at' => now(),
            ],
            [
                'id' => $otherLetterId,
                'organization_id' => $organizationId,
                'template_id' => $publishedTemplate->getKey(),
                'template_version_id' => $templateVersionId,
                'created_by_user_id' => $inactiveUser->getAuthIdentifier(),
                'recipient_name_snapshot' => 'Another member recipient',
                'field_values' => '{}',
                'output_format' => 'pdf',
                'rendered_document_path' => 'generated-letters/another-member-letter.pdf',
                'generated_at' => now()->subMinute(),
            ],
        ]);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/')
            ->assertOk()
            ->assertSee('<strong>2</strong>', false)
            ->assertSee('<strong>1</strong>', false)
            ->assertDontSee('Other organization template')
            ->assertSee('Create a letter')
            ->assertSee('Manage templates')
            ->assertDontSee('Create a template')
            ->assertSee('My recent recipient')
            ->assertSee('Another member recipient')
            ->assertSee(route('generated-letters.preview', $myLetterId), false)
            ->assertSee(route('generated-letters.download', $myLetterId), false)
            ->assertSee(route('generated-letters.preview', $otherLetterId), false)
            ->assertSee(route('generated-letters.download', $otherLetterId), false);

        DB::connection('letter')->table('generated_letters')->delete();
        $this->get('/')
            ->assertOk()
            ->assertSee('No generated letters yet')
            ->assertSee(route('letter-requests.index'), false);
    }

    public function test_template_filters_search_only_the_current_organization(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId, role: 'hr');

        LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Employment handbook',
            'category' => 'employment',
            'letter_type_id' => 'warning',
            'status' => 'draft',
        ]);
        LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'General policy',
            'category' => 'general',
            'letter_type_id' => 'offer',
            'status' => 'published',
        ]);
        LetterTemplate::query()->create([
            'organization_id' => $otherOrganizationId,
            'title' => 'Confidential general policy',
            'category' => 'general',
            'letter_type_id' => 'offer',
            'status' => 'published',
        ]);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/templates?search=policy&category=recruitment-onboarding&letter_type_id=offer&status=published')
            ->assertOk()
            ->assertSee('General policy')
            ->assertDontSee('Employment handbook')
            ->assertDontSee('Confidential general policy');
    }

    public function test_only_templates_that_have_never_been_published_can_be_deleted(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);

        $draftTemplate = LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Unpublished draft',
            'category' => 'employment',
            'status' => 'draft',
            'created_by_user_id' => $hr->getAuthIdentifier(),
        ]);
        $draftVersionId = (string) Str::ulid();
        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => $draftVersionId,
            'organization_id' => $organizationId,
            'template_id' => $draftTemplate->getKey(),
            'version_no' => 1,
            'status' => 'draft',
            'fields' => json_encode([], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Draft content</p>',
            'created_by_user_id' => $hr->getAuthIdentifier(),
            'created_at' => now(),
        ]);

        [$publishedTemplateId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'template_id' => $publishedTemplateId,
            'version_no' => 2,
            'status' => 'draft',
            'fields' => json_encode([], JSON_THROW_ON_ERROR),
            'body_html' => '<p>New draft based on a published template</p>',
            'created_by_user_id' => $hr->getAuthIdentifier(),
            'created_at' => now(),
        ]);

        $this->get(route('templates.index'))
            ->assertOk()
            ->assertSee('action="'.route('templates.destroy', $draftTemplate->getKey()).'"', false)
            ->assertDontSee('action="'.route('templates.destroy', $publishedTemplateId).'"', false);

        $this->delete(route('templates.destroy', $draftTemplate->getKey()))
            ->assertRedirect(route('templates.index'));
        $this->assertDatabaseMissing('letter_templates', ['id' => $draftTemplate->getKey()], 'letter');
        $this->assertDatabaseMissing('letter_template_versions', ['id' => $draftVersionId], 'letter');
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'letter_template.deleted',
            'subject_id' => $draftTemplate->getKey(),
        ], 'letter');

        $this->delete(route('templates.destroy', $publishedTemplateId))
            ->assertStatus(409);
        $this->assertDatabaseHas('letter_templates', [
            'id' => $publishedTemplateId,
            'status' => 'published',
        ], 'letter');
    }

    public function test_non_internal_users_cannot_access_pages_or_switch_organizations(): void
    {
        $organizationId = $this->createOrganization('non-internal', isInternal: false);
        $targetOrganizationId = $this->createOrganization('another-non-internal', isInternal: false);
        $user = User::factory()->create(['status' => 'active']);
        $this->giveMembership($user, $organizationId);

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertRedirect('/access-denied');

        $this->assertGuest();
        $this->get('/access-denied')
            ->assertOk()
            ->assertSee("You don't have access to Syazna Letter");
        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/templates/create')
            ->assertRedirect('/access-denied');
        $this->assertGuest();

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post('/organizations/switch', ['organization_id' => $targetOrganizationId])
            ->assertRedirect('/access-denied');
        $this->assertGuest();
    }

    public function test_internal_organization_members_can_sign_in_and_manage_any_active_organization(): void
    {
        $internalOrganizationId = $this->createOrganization('internal-operators');
        $targetOrganizationId = $this->createOrganization('internal-target', isInternal: false);
        $this->assertFalse((bool) DB::connection('core')->table('organizations')
            ->where('id', $targetOrganizationId)
            ->value('is_internal'));
        $user = User::factory()->create(['status' => 'active']);
        $this->giveMembership($user, $internalOrganizationId, role: 'employee');

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame($internalOrganizationId, session('letter.organization_id'));
        $this->get('/')
            ->assertOk()
            ->assertSee('Internal operator')
            ->assertSee('data-organization-switcher', false);
        $this->get('/administration/access')->assertOk();
        $this->get('/syazna/organizations')->assertOk();
        $this->get('/maintenance')->assertOk();

        $this->post('/organizations/switch', [
            'organization_id' => $targetOrganizationId,
        ])
            ->assertRedirect('/')
            ->assertSessionHas('letter.organization_id', $targetOrganizationId);

        $this->get('/templates/create')->assertOk();
        $this->get('/administration/members')->assertOk();
    }

    public function test_super_admin_without_internal_membership_can_sign_in_with_full_access(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->createOrganization('super-admin-non-internal', isInternal: false);
        $internalOrganizationId = $this->createOrganization('super-admin-internal-fallback');

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame($internalOrganizationId, session('letter.organization_id'));
        $this->get('/syazna/super-admin')->assertOk();
        $this->get('/syazna/organizations')->assertOk();
        $this->get('/administration/departments')->assertOk();
    }

    public function test_super_admin_defaults_to_an_active_organization_they_belong_to(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->createOrganization('super-admin-internal-fallback');
        $memberOrganizationId = $this->createOrganization('super-admin-member-organization', isInternal: false);
        $this->giveMembership($user, $memberOrganizationId);
        $subOrganizationId = $this->createSubOrganization($memberOrganizationId, 'Super Admin Division');
        DB::connection('core')->table('memberships')
            ->where('user_id', $user->getAuthIdentifier())
            ->where('organization_id', $memberOrganizationId)
            ->update(['sub_organization_id' => $subOrganizationId]);

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame($memberOrganizationId, session('letter.organization_id'));
    }

    public function test_internal_users_can_manage_maintenance_catalogs_and_audit_changes(): void
    {
        $organizationId = $this->createOrganization();
        $outsideOrganizationId = $this->createOrganization('outside-maintenance', isInternal: false);
        $nonInternalUser = User::factory()->create(['status' => 'active']);
        $this->giveMembership($nonInternalUser, $outsideOrganizationId, role: 'admin');

        $this->actingAs($nonInternalUser)
            ->withSession(['letter.organization_id' => $outsideOrganizationId])
            ->get('/maintenance')
            ->assertRedirect('/access-denied');
        $this->assertGuest();

        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $maintenancePage = $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/maintenance')
            ->assertOk()
            ->assertSee('ORGANIZATION')
            ->assertSee('Maintenance')
            ->assertSee('Letter categories');
        $navigation = $maintenancePage->getContent();
        $this->assertSame(
            1,
            preg_match('/<div class="nav-group">\s*<p class="sidebar-label">SYAZNA<\/p>(.*?)<\/div>/s', $navigation, $syaznaNavigation),
        );
        $this->assertStringContainsString('href="'.route('maintenance.index').'"', $syaznaNavigation[1]);
        $this->assertStringNotContainsString('<p class="sidebar-label">SYSTEM</p>', $navigation);

        $this->post('/maintenance/categories', [
            'name' => 'Restricted',
        ])->assertRedirectToRoute('maintenance.index');
        $this->put('/maintenance/categories/restricted', [
            'name' => 'General',
        ])->assertRedirectToRoute('maintenance.index');
        $this->post('/maintenance/types', [
            'category_id' => 'restricted',
            'name' => 'New letter',
        ])->assertRedirectToRoute('maintenance.index');
        $this->patch('/maintenance/types/new-letter/status', [
            'is_active' => false,
        ])->assertRedirectToRoute('maintenance.index');
        $this->patch('/maintenance/categories/restricted/status', [
            'is_active' => false,
        ])->assertRedirectToRoute('maintenance.index');
        $this->followingRedirects()
            ->from('/maintenance')
            ->patch('/maintenance/types/new-letter/status', ['is_active' => true])
            ->assertOk()
            ->assertSee('app-toast--error', false)
            ->assertSee('Activate the category before activating this letter type.');
        $this->patch('/maintenance/categories/restricted/status', [
            'is_active' => true,
        ])->assertRedirectToRoute('maintenance.index');

        $this->assertDatabaseHas('letter_type_categories', [
            'organization_id' => $organizationId,
            'id' => 'restricted',
            'name' => 'General',
            'sort_order' => 0,
        ], 'letter');
        $this->assertDatabaseHas('letter_types', [
            'organization_id' => $organizationId,
            'id' => 'new-letter',
            'is_active' => false,
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'actor_user_id' => $superAdmin->getAuthIdentifier(),
            'action' => 'letter.maintenance.category.created',
            'subject_type' => 'category',
            'subject_id' => 'restricted',
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'action' => 'letter.maintenance.type.deactivated',
            'subject_id' => 'new-letter',
        ], 'letter');
        $this->get('/maintenance')
            ->assertOk()
            ->assertSee('Recent maintenance changes')
            ->assertSee('Category created')
            ->assertSee('app-toast--success', false)
            ->assertSee($superAdmin->name)
            ->assertDontSee('<code>new-letter</code>', false);

        $catalog = app(LetterTypeCatalog::class);
        $this->assertFalse($catalog->isActive($organizationId, 'new-letter'));
        $this->assertFalse($catalog->types($organizationId)->contains('id', 'new-letter'));
        $this->assertTrue($catalog->types($organizationId, true)->contains('id', 'new-letter'));
        $this->assertTrue($catalog->categories($organizationId, true)->contains('id', 'restricted'));

        $this->post('/locale/switch', ['locale' => 'ms'])->assertRedirect();
        $this->get('/maintenance')
            ->assertOk()
            ->assertSee('Penyelenggaraan')
            ->assertSee('Kategori surat');
    }

    public function test_catalog_identifiers_are_generated_and_unused_items_can_be_permanently_deleted(): void
    {
        $organizationId = $this->createOrganization();
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $this->actingAs($superAdmin)->withSession(['letter.organization_id' => $organizationId]);

        $this->get('/maintenance?drawer=create-category')
            ->assertOk()
            ->assertDontSee('Identifier')
            ->assertDontSee('maintenance-category-id');
        $this->post('/maintenance/categories', [
            'id' => 'manually-chosen-category',
            'name' => 'Unused category',
        ])->assertRedirectToRoute('maintenance.index');
        $this->assertDatabaseHas('letter_type_categories', [
            'organization_id' => $organizationId,
            'id' => 'unused-category',
            'name' => 'Unused category',
        ], 'letter');

        $this->get('/maintenance?drawer=create-type')
            ->assertOk()
            ->assertDontSee('Identifier')
            ->assertDontSee('maintenance-type-id');
        $this->post('/maintenance/types', [
            'id' => 'manually-chosen-type',
            'category_id' => 'unused-category',
            'name' => 'Unused type',
        ])->assertRedirectToRoute('maintenance.index');
        $this->post('/maintenance/types', [
            'category_id' => 'unused-category',
            'name' => 'Offer',
        ])->assertRedirectToRoute('maintenance.index');
        $this->assertDatabaseHas('letter_types', [
            'organization_id' => $organizationId,
            'id' => 'unused-type',
            'category_id' => 'unused-category',
        ], 'letter');
        $this->assertDatabaseHas('letter_types', [
            'organization_id' => $organizationId,
            'id' => 'offer-2',
            'category_id' => 'unused-category',
        ], 'letter');

        [$templateId] = $this->createPublishedTemplate($organizationId);
        $this->get('/maintenance')
            ->assertOk()
            ->assertDontSee('Identifier')
            ->assertDontSee('<code>unused-category</code>', false)
            ->assertDontSee('<code>unused-type</code>', false)
            ->assertSee('data-confirm="Permanently delete this category and its letter types?"', false)
            ->assertSee('data-confirm="Permanently delete this letter type?"', false)
            ->assertSee('title="This category cannot be deleted while templates use it."', false)
            ->assertSee('title="This letter type cannot be deleted while templates use it."', false);
        $this->delete(route('maintenance.types.destroy', 'offer'))
            ->assertSessionHasErrors('type');
        $this->delete(route('maintenance.categories.destroy', 'recruitment-onboarding'))
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('letter_templates', [
            'id' => $templateId,
            'letter_type_id' => 'offer',
        ], 'letter');

        $this->delete(route('maintenance.types.destroy', 'unused-type'))
            ->assertRedirectToRoute('maintenance.index')
            ->assertSessionHas('status', 'Letter type permanently deleted.');
        $this->assertDatabaseMissing('letter_types', [
            'organization_id' => $organizationId,
            'id' => 'unused-type',
        ], 'letter');
        $this->delete(route('maintenance.categories.destroy', 'unused-category'))
            ->assertRedirectToRoute('maintenance.index')
            ->assertSessionHas('status', 'Category permanently deleted.');
        $this->assertDatabaseMissing('letter_type_categories', [
            'organization_id' => $organizationId,
            'id' => 'unused-category',
        ], 'letter');
        $this->assertDatabaseMissing('letter_types', [
            'organization_id' => $organizationId,
            'id' => 'offer-2',
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'action' => 'letter.maintenance.type.deleted',
            'subject_id' => 'unused-type',
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'action' => 'letter.maintenance.category.deleted',
            'subject_id' => 'unused-category',
        ], 'letter');
    }

    public function test_letter_categories_and_types_are_ordered_alphabetically(): void
    {
        $organizationId = $this->createOrganization();
        $letter = DB::connection('letter');
        $letter->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', 'conduct-performance')
            ->update(['name' => 'Alpha category', 'sort_order' => 60]);
        $letter->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', 'recruitment-onboarding')
            ->update(['name' => 'Zulu category', 'sort_order' => 0]);
        $letter->table('letter_types')
            ->where('organization_id', $organizationId)
            ->where('id', 'warning')
            ->update(['name' => 'Zulu type', 'sort_order' => 0]);
        $letter->table('letter_types')
            ->where('organization_id', $organizationId)
            ->where('id', 'offer')
            ->update(['name' => 'Beta type', 'sort_order' => 0]);
        $letter->table('letter_types')->insert([
            'organization_id' => $organizationId,
            'id' => 'alpha-type',
            'category_id' => 'conduct-performance',
            'name' => 'Alpha type',
            'sort_order' => 90,
            'is_active' => true,
        ]);

        $catalog = app(LetterTypeCatalog::class);
        $this->assertSame(
            ['Alpha category', 'Zulu category'],
            $catalog->categories($organizationId, includeInactive: true)->pluck('name')->all(),
        );
        $this->assertSame(
            ['Alpha type', 'Zulu type', 'Beta type'],
            $catalog->types($organizationId, includeInactive: true)->pluck('name')->all(),
        );

        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $this->actingAs($superAdmin)->withSession(['letter.organization_id' => $organizationId])
            ->get('/maintenance')
            ->assertOk()
            ->assertSeeInOrder(['Alpha category', 'Zulu category'])
            ->assertSeeInOrder(['Alpha type', 'Beta type', 'Zulu type'])
            ->assertDontSee('Sort order')
            ->assertDontSee('name="sort_order"', false);
    }

    public function test_maintenance_catalogs_and_mode_are_scoped_to_the_selected_organization(): void
    {
        $organizationA = $this->createOrganization();
        $organizationB = $this->createOrganization('second-letter-test-organization');
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationA, role: 'employee');

        $this->actingAs($superAdmin)->withSession(['letter.organization_id' => $organizationA]);
        $this->post('/maintenance/categories', [
            'name' => 'Organization A category',
        ])->assertRedirectToRoute('maintenance.index');
        $this->post('/maintenance/types', [
            'category_id' => 'organization-a-category',
            'name' => 'Organization A type',
        ])->assertRedirectToRoute('maintenance.index');

        $this->withSession(['letter.organization_id' => $organizationB])
            ->get('/maintenance')
            ->assertOk()
            ->assertDontSee('Organization A category')
            ->assertDontSee('Organization A type');
        $this->post('/maintenance/categories', [
            'name' => 'Organization B category',
        ])->assertRedirectToRoute('maintenance.index');
        $this->post('/maintenance/types', [
            'category_id' => 'organization-b-category',
            'name' => 'Organization B type',
        ])->assertRedirectToRoute('maintenance.index');

        $this->withSession(['letter.organization_id' => $organizationA])
            ->patch('/maintenance/system-mode', ['enabled' => true])
            ->assertRedirectToRoute('maintenance.index');

        $catalog = app(LetterTypeCatalog::class);
        $this->assertSame('Organization A type', $catalog->findForDisplay($organizationA, 'organization-a-type')->name);
        $this->assertSame('Organization B type', $catalog->findForDisplay($organizationB, 'organization-b-type')->name);
        $maintenanceMode = app(SystemMaintenanceMode::class);
        $this->assertTrue($maintenanceMode->isEnabled($organizationA));
        $this->assertFalse($maintenanceMode->isEnabled($organizationB));

        $member = User::factory()->create(['status' => 'active']);
        $this->giveMembership($member, $organizationB);
        $this->actingAs($member)
            ->withSession(['letter.organization_id' => $organizationB])
            ->get('/')
            ->assertOk()
            ->assertSee('Welcome, '.$member->name);
    }

    public function test_letter_pages_resolve_catalog_labels_within_the_active_organization(): void
    {
        $organizationA = $this->createOrganization();
        $organizationB = $this->createOrganization('catalog-isolation-organization');
        $user = User::factory()->create(['status' => 'active']);
        $this->giveMembership($user, $organizationA, role: 'hr');
        $this->giveMembership($user, $organizationB, role: 'hr');

        foreach ([
            [$organizationA, 'Organization A category', 'Organization A type'],
            [$organizationB, 'Organization B category', 'Organization B type'],
        ] as [$organizationId, $categoryName, $typeName]) {
            DB::connection('letter')->table('letter_type_categories')
                ->where('organization_id', $organizationId)
                ->where('id', 'recruitment-onboarding')
                ->update(['name' => $categoryName]);
            DB::connection('letter')->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('id', 'offer')
                ->update(['name' => $typeName]);
        }

        [$templateA, $versionA] = $this->createPublishedTemplate($organizationA);
        [$templateB, $versionB] = $this->createPublishedTemplate($organizationB);
        foreach ([
            [$organizationA, $templateA, $versionA, 'Organization A recipient'],
            [$organizationB, $templateB, $versionB, 'Organization B recipient'],
        ] as [$organizationId, $templateId, $versionId, $recipientName]) {
            DB::connection('letter')->table('generated_letters')->insert([
                'id' => (string) Str::ulid(),
                'organization_id' => $organizationId,
                'template_id' => $templateId,
                'template_version_id' => $versionId,
                'recipient_name_snapshot' => $recipientName,
                'field_values' => json_encode([], JSON_THROW_ON_ERROR),
                'output_format' => 'pdf',
                'generated_at' => now(),
            ]);
        }

        $this->actingAs($user)->withSession(['letter.organization_id' => $organizationA]);
        $this->get('/templates?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization A category')
            ->assertSee('Organization A type')
            ->assertDontSee('Organization B category')
            ->assertDontSee('Organization B type');
        $this->get('/letters/request?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization A category')
            ->assertSee('Organization A type')
            ->assertDontSee('Organization B category')
            ->assertDontSee('Organization B type');
        $this->get('/generated-letters?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization A recipient')
            ->assertSee('Organization A category')
            ->assertSee('Organization A type')
            ->assertDontSee('Organization B recipient')
            ->assertDontSee('Organization B category')
            ->assertDontSee('Organization B type');

        $this->withSession(['letter.organization_id' => $organizationB]);
        $this->get('/templates?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization B category')
            ->assertSee('Organization B type')
            ->assertDontSee('Organization A category')
            ->assertDontSee('Organization A type');
        $this->get('/letters/request?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization B category')
            ->assertSee('Organization B type')
            ->assertDontSee('Organization A category')
            ->assertDontSee('Organization A type');
        $this->get('/generated-letters?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Organization B recipient')
            ->assertSee('Organization B category')
            ->assertSee('Organization B type')
            ->assertDontSee('Organization A recipient')
            ->assertDontSee('Organization A category')
            ->assertDontSee('Organization A type');
    }

    public function test_templates_and_generated_letters_can_be_scoped_to_sub_organizations(): void
    {
        Storage::fake('letter-private');
        $organizationId = $this->createOrganization();
        $subsidiaryA = $this->createSubOrganization($organizationId, 'Subsidiary A');
        $subsidiaryB = $this->createSubOrganization($organizationId, 'Subsidiary B');
        $hr = User::factory()->create(['status' => 'active']);
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $recipient = User::factory()->create(['status' => 'active']);
        $this->giveMembership($recipient, $organizationId);
        $recipientMembershipId = $this->membershipId($recipient, $organizationId);

        $this->actingAs($hr)->withSession(['letter.organization_id' => $organizationId]);
        $this->get('/templates/create')
            ->assertOk()
            ->assertSee('name="scope"', false)
            ->assertSee('value="organization" selected', false)
            ->assertDontSee('<option value="all"', false)
            ->assertSee('Letter Test Organization')
            ->assertSee('Subsidiary A')
            ->assertSee('Subsidiary B');

        $this->post('/templates', [
            'title' => 'Subsidiary A template',
            'scope' => $subsidiaryA,
            'letter_type_id' => 'offer',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Dear {{recipient_name}}</p>',
        ])->assertRedirect(route('templates.index'));
        $subsidiaryTemplate = LetterTemplate::query()
            ->where('title', 'Subsidiary A template')
            ->firstOrFail();
        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $subsidiaryTemplate->getKey())
            ->firstOrFail();
        $this->assertSame($subsidiaryA, $subsidiaryTemplate->getAttribute('sub_organization_id'));
        $this->assertSame('sub_organization', $subsidiaryTemplate->getAttribute('scope'));
        $this->assertSame($subsidiaryA, $version->sub_organization_id);

        $this->from('/templates/create')->post('/templates', [
            'title' => 'All-scope created template',
            'scope' => 'all',
            'letter_type_id' => 'offer',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'body_html' => '<p>All-scope template</p>',
        ])->assertRedirect('/templates/create')
            ->assertSessionHasErrors('scope');
        $this->assertDatabaseMissing('letter_templates', [
            'title' => 'All-scope created template',
        ], 'letter');

        $otherOrganizationId = $this->createOrganization('foreign-subsidiary-scope-test');
        $foreignSubsidiary = $this->createSubOrganization($otherOrganizationId, 'Foreign subsidiary');
        $this->from('/templates/create')
            ->post('/templates', [
                'title' => 'Foreign scope template',
                'scope' => $foreignSubsidiary,
                'letter_type_id' => 'offer',
                'fields_json' => '[]',
                'body_html' => '<p>Invalid scope</p>',
            ])
            ->assertRedirect('/templates/create')
            ->assertSessionHasErrors('scope');
        $this->assertDatabaseMissing('letter_templates', [
            'title' => 'Foreign scope template',
        ], 'letter');

        [$allScopeTemplateId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_templates')
            ->where('id', $allScopeTemplateId)
            ->update(['title' => 'All-scope template']);
        $this->get(route('templates.edit', $allScopeTemplateId))
            ->assertOk()
            ->assertSee('value="organization" selected', false)
            ->assertDontSee('<option value="all"', false);
        [$organizationTemplateId, $organizationVersionId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_templates')
            ->where('id', $organizationTemplateId)
            ->update([
                'title' => 'Organization-only template',
                'scope' => 'organization',
            ]);
        [$subsidiaryBTemplateId, $subsidiaryBVersionId] = $this->createPublishedTemplate($organizationId);
        DB::connection('letter')->table('letter_templates')
            ->where('id', $subsidiaryBTemplateId)
            ->update([
                'title' => 'Subsidiary B template',
                'sub_organization_id' => $subsidiaryB,
                'scope' => 'sub_organization',
            ]);
        DB::connection('letter')->table('letter_template_versions')
            ->where('id', $subsidiaryBVersionId)
            ->update(['sub_organization_id' => $subsidiaryB]);
        $this->post(route('templates.publish', $subsidiaryTemplate->getKey()))
            ->assertRedirect(route('templates.index'));

        $this->get('/templates?scope='.$subsidiaryA)
            ->assertOk()
            ->assertSee('Subsidiary A template')
            ->assertDontSee('Organization-only template')
            ->assertDontSee('Subsidiary B template');
        $this->get('/templates?scope=organization')
            ->assertOk()
            ->assertSee('Organization-only template')
            ->assertDontSee('Subsidiary A template')
            ->assertDontSee('Subsidiary B template');
        $this->get('/templates?scope=all')
            ->assertOk()
            ->assertSee('All-scope template')
            ->assertDontSee('Organization-only template');
        $this->get('/letters/request?scope='.$subsidiaryA)
            ->assertOk()
            ->assertSee('Subsidiary A template')
            ->assertDontSee('Organization-only template')
            ->assertDontSee('Subsidiary B template');
        $this->get('/letters/request?scope=all')
            ->assertOk()
            ->assertSee('All-scope template')
            ->assertSee('All of Letter Test Organization')
            ->assertDontSee('Organization-only template');

        $this->get(route('letter-requests.create', $subsidiaryTemplate->getKey()))
            ->assertOk()
            ->assertSee('name="sub_organization_id"', false)
            ->assertDontSee('value="organization"', false)
            ->assertSee('value="'.$subsidiaryA.'" selected', false);
        $this->get(route('letter-requests.create', $allScopeTemplateId))
            ->assertOk()
            ->assertSee('value="organization"', false)
            ->assertSee('value="'.$subsidiaryA.'"', false)
            ->assertSee('value="'.$subsidiaryB.'"', false);
        $this->get(route('letter-requests.create', $organizationTemplateId))
            ->assertOk()
            ->assertSee('value="organization" selected', false)
            ->assertDontSee('value="'.$subsidiaryA.'"', false)
            ->assertDontSee('value="'.$subsidiaryB.'"', false);
        $this->from(route('letter-requests.create', $subsidiaryTemplate->getKey()))
            ->post(route('letter-requests.store', $subsidiaryTemplate->getKey()), [
                'template_version_id' => $version->id,
                'sub_organization_id' => $foreignSubsidiary,
                'field_values' => ['recipient_name' => $recipientMembershipId],
            ])
            ->assertRedirect(route('letter-requests.create', $subsidiaryTemplate->getKey()))
            ->assertSessionHasErrors('sub_organization_id');
        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());
        $this->from(route('letter-requests.create', $organizationTemplateId))
            ->post(route('letter-requests.store', $organizationTemplateId), [
                'template_version_id' => $organizationVersionId,
                'sub_organization_id' => $subsidiaryA,
                'field_values' => ['recipient_name' => $recipientMembershipId],
            ])
            ->assertRedirect(route('letter-requests.create', $organizationTemplateId))
            ->assertSessionHasErrors('sub_organization_id');
        $this->assertSame(0, DB::connection('letter')->table('generated_letters')->count());
        $this->post(route('letter-requests.store', $subsidiaryTemplate->getKey()), [
            'template_version_id' => $version->id,
            'sub_organization_id' => $subsidiaryA,
            'field_values' => ['recipient_name' => $recipientMembershipId],
        ])->assertRedirect();

        $generatedLetter = DB::connection('letter')->table('generated_letters')
            ->where('template_id', $subsidiaryTemplate->getKey())
            ->firstOrFail();
        $this->assertSame($subsidiaryA, $generatedLetter->sub_organization_id);
        $this->get('/generated-letters?scope='.$subsidiaryA)
            ->assertOk()
            ->assertSee($recipient->getAttribute('name'))
            ->assertSee('Subsidiary A')
            ->assertDontSee('Subsidiary B template');
        $this->get('/generated-letters?scope=organization')
            ->assertOk()
            ->assertDontSee($recipient->getAttribute('name'));
        $this->get('/administration/activity?scope='.$subsidiaryA)
            ->assertOk()
            ->assertSee('Subsidiary A template')
            ->assertSee($recipient->getAttribute('name'))
            ->assertSee('Subsidiary A');
        $this->get('/administration/activity?scope=organization')
            ->assertOk()
            ->assertDontSee($recipient->getAttribute('name'));

        $this->get(route('templates.edit', $subsidiaryTemplate->getKey()))
            ->assertOk()
            ->assertSee('value="'.$subsidiaryA.'" selected', false);
        $this->put(route('templates.update', $subsidiaryTemplate->getKey()), [
            'title' => 'Subsidiary A template',
            'scope' => $subsidiaryB,
            'letter_type_id' => 'offer',
            'fields_json' => json_encode(
                json_decode($version->fields, true, 512, JSON_THROW_ON_ERROR),
                JSON_THROW_ON_ERROR,
            ),
            'header_html' => $version->header_html,
            'body_html' => $version->body_html,
            'footer_html' => $version->footer_html,
        ])->assertRedirect(route('templates.edit', $subsidiaryTemplate->getKey()));
        $this->assertSame('sub_organization', $subsidiaryTemplate->fresh()->getAttribute('scope'));
        $latestVersion = DB::connection('letter')->table('letter_template_versions')
            ->where('template_id', $subsidiaryTemplate->getKey())
            ->orderByDesc('version_no')
            ->firstOrFail();
        $this->assertSame($subsidiaryB, $latestVersion->sub_organization_id);
        $this->assertSame($subsidiaryA, DB::connection('letter')->table('letter_template_versions')
            ->where('id', $version->id)
            ->value('sub_organization_id'));

        $this->assertDatabaseHas('letter_templates', [
            'id' => $organizationTemplateId,
            'sub_organization_id' => null,
            'scope' => 'organization',
        ], 'letter');
    }

    public function test_super_admin_can_toggle_system_maintenance_mode_and_retain_access(): void
    {
        $organizationId = $this->createOrganization();
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/maintenance')
            ->assertOk()
            ->assertSee('Organization maintenance mode')
            ->assertSee('Enable maintenance mode');

        $this->patch('/maintenance/system-mode', ['enabled' => true])
            ->assertRedirectToRoute('maintenance.index')
            ->assertSessionHas('status', 'Maintenance mode enabled.');

        $this->assertDatabaseHas('letter_system_settings', [
            'organization_id' => $organizationId,
            'setting_key' => 'maintenance_mode',
            'setting_value' => '1',
            'updated_by_user_id' => $superAdmin->getAuthIdentifier(),
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'actor_user_id' => $superAdmin->getAuthIdentifier(),
            'action' => 'letter.maintenance.mode.enabled',
            'subject_type' => 'system',
            'subject_id' => 'maintenance_mode',
        ], 'letter');
        $this->get('/')->assertOk()->assertSee('Welcome, '.$superAdmin->name);
        $this->post('/logout')->assertRedirectToRoute('login');
        $this->followingRedirects()
            ->post('/login', [
                'email' => $superAdmin->email,
                'password' => 'password',
            ])
            ->assertOk()
            ->assertSee('Welcome, '.$superAdmin->name);
        $this->assertAuthenticatedAs($superAdmin);

        $this->patch('/maintenance/system-mode', ['enabled' => false])
            ->assertRedirectToRoute('maintenance.index')
            ->assertSessionHas('status', 'Maintenance mode disabled.');

        $this->assertDatabaseHas('letter_system_settings', [
            'organization_id' => $organizationId,
            'setting_key' => 'maintenance_mode',
            'setting_value' => '0',
        ], 'letter');
        $this->assertDatabaseHas('maintenance_audits', [
            'organization_id' => $organizationId,
            'action' => 'letter.maintenance.mode.disabled',
            'subject_id' => 'maintenance_mode',
        ], 'letter');
    }

    public function test_internal_members_can_access_all_pages_during_maintenance(): void
    {
        $organizationId = $this->createOrganization();
        $member = User::factory()->create([
            'status' => 'active',
            'password' => Hash::make('maintenance-password'),
        ]);
        $this->giveMembership($member, $organizationId);
        DB::connection('letter')->table('letter_system_settings')->insert([
            'organization_id' => $organizationId,
            'setting_key' => 'maintenance_mode',
            'setting_value' => '1',
            'updated_by_user_id' => null,
            'updated_at' => now(),
        ]);

        $this->get('/')->assertRedirectToRoute('login');

        $this->followingRedirects()
            ->post('/login', [
                'email' => $member->email,
                'password' => 'maintenance-password',
            ])
            ->assertOk()
            ->assertSee('Welcome, '.$member->name);

        $this->assertAuthenticatedAs($member);
        $this->get('/templates')->assertOk();
        $this->get('/system-maintenance')
            ->assertRedirectToRoute('home');

        $this->post('/logout')->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_templates_cannot_choose_inactive_catalog_items_but_can_display_existing_assignments(): void
    {
        $organizationId = $this->createOrganization();
        $hr = User::factory()->create(['status' => 'active']);
        $this->giveMembership($hr, $organizationId, role: 'hr');
        [$templateId] = $this->createPublishedTemplate($organizationId);
        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);
        $this->giveMembership($superAdmin, $organizationId, role: 'employee');
        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->patch('/maintenance/types/offer/status', ['is_active' => false])
            ->assertRedirectToRoute('maintenance.index');

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/templates/'.$templateId.'/edit')
            ->assertOk()
            ->assertSee('Offer (Inactive)');

        $this->from('/templates/create')
            ->post('/templates', [
                'title' => 'Must not use an inactive type',
                'scope' => 'organization',
                'letter_type_id' => 'offer',
                'fields_json' => '[]',
                'body_html' => '<p>Draft content</p>',
            ])
            ->assertSessionHasErrors('letter_type_id');

        $this->get('/templates/create')
            ->assertOk()
            ->assertSee('name="letter_type_id"', false)
            ->assertDontSee('value="offer"', false);

        $this->actingAs($superAdmin)->withSession(['letter.organization_id' => $organizationId]);
        $this->patch('/maintenance/types/warning/status', ['is_active' => false])
            ->assertRedirectToRoute('maintenance.index');
        $this->get('/templates/create')
            ->assertOk()
            ->assertSee('No active letter types')
            ->assertDontSee('name="letter_type_id"', false);

        $displayType = app(LetterTypeCatalog::class)->findForDisplay($organizationId, 'offer');
        $this->assertFalse((bool) $displayType->is_active);
        $this->assertSame('Offer', $displayType->name);
    }

    public function test_internal_users_and_unassociated_super_admins_can_manage_organizations(): void
    {
        $organizationId = $this->createOrganization();
        $this->createSubOrganization($organizationId, 'North Division');
        $member = User::factory()->create(['status' => 'active']);
        $this->giveMembership($member, $organizationId);

        $this->actingAs($member)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/syazna/organization-settings')
            ->assertNotFound();

        $this->get('/syazna/organizations')
            ->assertOk()
            ->assertSee('Organizations')
            ->assertSee('Add organization');

        $superAdmin = User::factory()->create([
            'status' => 'active',
            'is_super_admin' => true,
        ]);

        $this->actingAs($superAdmin)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/syazna/organization-settings')
            ->assertNotFound();

        $this->get('/syazna/organizations')
            ->assertOk();
    }

    public function test_department_management_respects_owner_scope_and_assigned_members(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        $subOrganizationId = (string) Str::ulid();
        DB::connection('core')->table('sub_organizations')->insert([
            'id' => $subOrganizationId,
            'organization_id' => $organizationId,
            'name' => 'Letter Subsidiary',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->post('/administration/departments', ['name' => 'Finance'])
            ->assertRedirectToRoute('admin.departments.index');
        $organizationDepartment = DB::connection('core')->table('departments')
            ->where('organization_id', $organizationId)
            ->whereNull('sub_organization_id')
            ->firstOrFail();

        $this->post('/administration/departments', [
            'name' => 'Finance',
            'sub_organization_id' => $subOrganizationId,
        ])->assertRedirectToRoute('admin.departments.index');

        $this->post('/administration/departments', ['name' => 'finance'])
            ->assertSessionHasErrors('name');

        DB::connection('core')->table('departments')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $otherOrganizationId,
            'sub_organization_id' => null,
            'scope_id' => $otherOrganizationId,
            'name' => 'Other organization department',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = User::factory()->create(['status' => 'active']);
        $this->giveMembership($member, $organizationId);
        DB::connection('core')->table('memberships')
            ->where('user_id', $member->getAuthIdentifier())
            ->update(['department_id' => $organizationDepartment->id]);

        $this->put('/administration/departments/'.$organizationDepartment->id, [
            'name' => 'Finance',
            'sub_organization_id' => $subOrganizationId,
        ])->assertSessionHasErrors('sub_organization_id');

        $this->get('/administration/departments?scope='.$subOrganizationId)
            ->assertOk()
            ->assertSee('Letter Subsidiary')
            ->assertSee('Finance')
            ->assertDontSee('Other organization department');

        $employee = User::factory()->create(['status' => 'active']);
        $this->giveMembership($employee, $organizationId);
        $this->actingAs($employee)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/administration/departments')
            ->assertOk();
    }

    public function test_internal_members_can_view_organization_generated_letters(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        Storage::fake('letter-private');

        $createLetter = function (string $orgId, string $title, string $recipient, ?string $path) use ($hr): string {
            $template = LetterTemplate::query()->create([
                'organization_id' => $orgId,
                'title' => $title,
                'category' => 'employment',
                'letter_type_id' => 'offer',
                'status' => 'published',
            ]);
            $versionId = (string) Str::ulid();
            DB::connection('letter')->table('letter_template_versions')->insert([
                'id' => $versionId,
                'organization_id' => $orgId,
                'template_id' => $template->getKey(),
                'version_no' => 1,
                'status' => 'published',
                'fields' => json_encode([], JSON_THROW_ON_ERROR),
                'body_html' => '<p>Template content</p>',
                'created_by_user_id' => $hr->getAuthIdentifier(),
                'created_at' => now(),
            ]);
            $letterId = (string) Str::ulid();
            DB::connection('letter')->table('generated_letters')->insert([
                'id' => $letterId,
                'organization_id' => $orgId,
                'template_id' => $template->getKey(),
                'template_version_id' => $versionId,
                'created_by_user_id' => $hr->getAuthIdentifier(),
                'recipient_name_snapshot' => $recipient,
                'recipient_snapshot' => json_encode(['private' => 'recipient secret'], JSON_THROW_ON_ERROR),
                'field_values' => json_encode(['private' => 'field value secret'], JSON_THROW_ON_ERROR),
                'output_format' => 'pdf',
                'rendered_document_path' => $path,
                'generated_at' => now(),
                'created_at' => now(),
            ]);

            return $letterId;
        };

        $storedPath = 'letters/'.$organizationId.'/offer.pdf';
        Storage::disk('letter-private')->put($storedPath, 'private PDF');
        $letterId = $createLetter($organizationId, 'Offer template', 'Active recipient', $storedPath);
        $createLetter($otherOrganizationId, 'Other organization template', 'Other recipient', null);

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/generated-letters?search=Offer&category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Active recipient')
            ->assertSee('Offer template')
            ->assertSee('v1')
            ->assertDontSee('<th>Category</th>', false)
            ->assertDontSee('<th>Format</th>', false)
            ->assertSee('View')
            ->assertSee('Download')
            ->assertDontSee('Regenerate PDF')
            ->assertSee(route('generated-letters.preview', $letterId))
            ->assertDontSee('Other recipient')
            ->assertDontSee('field value secret')
            ->assertDontSee('recipient secret');

        $this->get('/generated-letters/'.$letterId.'/view')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="letter-'.$letterId.'.pdf"')
            ->assertStreamedContent('private PDF');

        $this->get('/generated-letters/'.$letterId.'/download')
            ->assertDownload('letter-'.$letterId.'.pdf');

        $member = User::factory()->create(['status' => 'active']);
        $this->giveMembership($member, $organizationId);
        $this->actingAs($member)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/generated-letters')
            ->assertOk();
        $this->get('/generated-letters/'.$letterId.'/view')
            ->assertOk()
            ->assertStreamedContent('private PDF');
    }

    public function test_login_rejects_a_user_without_active_organization_access(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->from('/login')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertRedirect('/access-denied');

        $this->assertGuest();
        $this->get('/access-denied')->assertOk();
    }

    public function test_inactive_memberships_cannot_access_letter(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId, 'inactive');

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect('/access-denied');
        $this->assertGuest();
    }

    public function test_template_list_only_shows_records_in_the_active_organization(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $activeOrganizationId = $this->createOrganization();
        $otherOrganizationId = $this->createOrganization();
        $this->giveMembership($user, $activeOrganizationId, role: 'hr');

        LetterTemplate::query()->create([
            'organization_id' => $activeOrganizationId,
            'title' => 'Active organization template',
            'category' => 'employment',
            'status' => 'draft',
        ]);
        LetterTemplate::query()->create([
            'organization_id' => $otherOrganizationId,
            'title' => 'Other organization template',
            'category' => 'employment',
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $activeOrganizationId])
            ->get('/templates')
            ->assertOk()
            ->assertSee('Active organization template')
            ->assertDontSee('Other organization template');
    }

    public function test_internal_members_can_create_templates_regardless_of_membership_role(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($user, $organizationId);

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/templates/create')
            ->assertOk();
    }

    public function test_hr_can_create_a_draft_template_without_selecting_its_organization(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $activeOrganizationId = $this->createOrganization();
        $spoofedOrganizationId = $this->createOrganization();
        $this->giveMembership($user, $activeOrganizationId, role: 'hr');

        $this->actingAs($user)
            ->withSession(['letter.organization_id' => $activeOrganizationId])
            ->from(route('templates.create'))
            ->post('/templates', [
                'title' => 'Missing letter type',
                'fields_json' => '[]',
            ])
            ->assertRedirect(route('templates.create'))
            ->assertSessionHasErrors('letter_type_id');

        $this->from(route('templates.create'))
            ->post('/templates', [
                'title' => 'Missing recipient field',
                'scope' => 'organization',
                'letter_type_id' => 'offer',
                'fields_json' => '[]',
            ])
            ->assertRedirect(route('templates.create'))
            ->assertSessionHasErrors('fields_json');

        $this->post('/templates', [
            'title' => 'Offer of employment',
            'description' => 'Draft for new hires.',
            'scope' => 'organization',
            'letter_type_id' => 'offer',
            'category' => 'employment',
            'tag' => 'Onboarding',
            'fields_json' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'organization_id' => $spoofedOrganizationId,
        ])
            ->assertRedirect(route('templates.index'))
            ->assertSessionHas('status');

        $template = DB::connection('letter')->table('letter_templates')->first();
        $this->assertNotNull($template);
        $this->assertSame($activeOrganizationId, $template->organization_id);
        $this->assertSame('draft', $template->status);
        $this->assertSame('offer', $template->letter_type_id);
        $this->assertSame($user->getAuthIdentifier(), $template->created_by_user_id);

        $version = DB::connection('letter')->table('letter_template_versions')->first();
        $this->assertNotNull($version);
        $this->assertSame($activeOrganizationId, $version->organization_id);
        $this->assertSame($template->id, $version->template_id);
        $this->assertSame(1, (int) $version->version_no);
        $this->assertSame('draft', $version->status);
        $this->assertSame([
            ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
        ], json_decode($version->fields, true, 512, JSON_THROW_ON_ERROR));

        $auditLog = AuditLog::query()->first();
        $this->assertNotNull($auditLog);
        $this->assertSame($activeOrganizationId, $auditLog->organization_id);
        $this->assertSame($user->getAuthIdentifier(), $auditLog->actor_user_id);
        $this->assertSame('letter_template.created', $auditLog->action);
        $this->assertSame('Offer of employment', $auditLog->changes['template_title']);
        $this->assertSame('offer', $auditLog->changes['letter_type_id']);
        $this->assertSame('Offer', $auditLog->changes['letter_type_name']);
        $this->assertSame(1, $auditLog->changes['version_no']);
        $this->assertSame($version->id, $auditLog->changes['version_id']);
    }

    public function test_generated_letter_filters_match_the_template_type(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $organizationId = $this->createOrganization();
        $this->giveMembership($hr, $organizationId, role: 'hr');
        Storage::fake('letter-private');

        $template = LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Offer template',
            'category' => 'recruitment',
            'letter_type_id' => 'offer',
            'status' => 'published',
        ]);
        $versionId = (string) Str::ulid();
        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => $versionId,
            'organization_id' => $organizationId,
            'template_id' => $template->getKey(),
            'version_no' => 1,
            'status' => 'published',
            'fields' => json_encode([], JSON_THROW_ON_ERROR),
            'body_html' => '<p>Offer content</p>',
            'created_at' => now(),
        ]);
        DB::connection('letter')->table('generated_letters')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'template_id' => $template->getKey(),
            'template_version_id' => $versionId,
            'recipient_name_snapshot' => 'Alex Offer',
            'field_values' => json_encode([], JSON_THROW_ON_ERROR),
            'output_format' => 'pdf',
            'generated_at' => now(),
        ]);

        $this->actingAs($hr)
            ->withSession(['letter.organization_id' => $organizationId])
            ->get('/generated-letters?category=recruitment-onboarding&letter_type_id=offer')
            ->assertOk()
            ->assertSee('Alex Offer')
            ->assertSee('Offer template')
            ->assertSee('Recruitment & onboarding')
            ->assertSee('Offer');
    }

    public function test_sign_out_ends_the_local_session_and_returns_to_the_login_page(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_the_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_template_html_sections_share_a_seven_megabyte_request_limit(): void
    {
        $content = app(LetterTemplateContent::class);
        $content->assertTemplateContentFitsRequest(
            str_repeat('a', 3_000_000),
            str_repeat('b', 3_000_000),
            str_repeat('c', 1_000_000),
        );

        $this->expectException(ValidationException::class);
        $content->assertTemplateContentFitsRequest(
            str_repeat('a', 3_000_000),
            str_repeat('b', 3_000_000),
            str_repeat('c', 1_000_001),
        );
    }

    /**
     * @return array{string, string}
     */
    private function createPublishedTemplate(string $organizationId): array
    {
        $template = LetterTemplate::query()->create([
            'organization_id' => $organizationId,
            'title' => 'Test letter',
            'description' => 'Template used by letter generation tests.',
            'category' => 'employment',
            'letter_type_id' => 'offer',
            'tag' => null,
            'status' => 'published',
            'created_by_user_id' => null,
            'updated_by_user_id' => null,
        ]);
        $versionId = (string) Str::ulid();
        $now = now();

        DB::connection('letter')->table('letter_template_versions')->insert([
            'id' => $versionId,
            'organization_id' => $organizationId,
            'template_id' => $template->getKey(),
            'version_no' => 1,
            'status' => 'published',
            'fields' => json_encode([
                ['key' => 'recipient_name', 'label' => 'Recipient name', 'type' => 'text', 'required' => true],
            ], JSON_THROW_ON_ERROR),
            'header_html' => '<p>Company letterhead</p><img src="'.$this->tinyPngDataUri().'" alt="Logo" style="width:70%">',
            'body_html' => '<p>Dear {{recipient_name}}, your letter is ready.</p>',
            'footer_html' => '<p>Confidential</p>',
            'created_by_user_id' => null,
            'created_at' => $now,
            'published_at' => $now,
        ]);

        return [(string) $template->getKey(), $versionId];
    }

    private function tinyPngDataUri(): string
    {
        return $this->pngDataUri('');
    }

    private function tinyWebpBytes(): string
    {
        if (! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required for this test.');
        }

        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagewebp($image, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($image);

        $this->assertIsString($bytes);
        $this->assertNotSame('', $bytes);

        return $bytes;
    }

    private function webpArtworkBytes(int $height): string
    {
        if (! \function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is required for this test.');
        }

        $image = imagecreatetruecolor(2480, $height);
        ob_start();
        imagewebp($image, null, 90);
        $bytes = ob_get_clean();
        imagedestroy($image);

        $this->assertIsString($bytes);
        $this->assertNotSame('', $bytes);

        return $bytes;
    }

    private function stageTemplateChunk(
        string $uploadId,
        int $chunkIndex,
        int $chunkCount,
        string $contentType,
        string $chunkData,
    ): TestResponse {
        $csrfToken = $this->app['session.store']->token();
        $key = hash('sha256', 'template-content-upload:'.$csrfToken, true);
        $initializationVector = random_bytes(12);
        $authenticationTag = '';
        $cipherText = openssl_encrypt(
            $chunkData,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag,
            'template-content-upload',
        );
        $this->assertIsString($cipherText);
        $protectedChunk = $initializationVector.$cipherText.$authenticationTag;
        $encodedChunk = rtrim(strtr(base64_encode($protectedChunk), '+/', '-_'), '=');
        $url = route('templates.uploads.chunks', [
            'uploadId' => $uploadId,
            'chunkIndex' => $chunkIndex,
            'chunkCount' => $chunkCount,
        ]).'?chunk_data='.$encodedChunk;

        return $this->call('PUT', $url, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrfToken,
            'HTTP_X_UPLOAD_CONTENT_TYPE' => $contentType,
        ]);
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function saveTemplateWithoutBody(string $method, string $url, array $payload): TestResponse
    {
        $serializedPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        $payloadUploadId = (string) Str::uuid();
        $chunks = str_split($serializedPayload, TemplateContentUploadStore::CHUNK_BYTES);
        foreach ($chunks as $index => $chunk) {
            $this->stageTemplateChunk(
                $payloadUploadId,
                $index,
                \count($chunks),
                'application/json',
                $chunk,
            )->assertOk();
        }

        $csrfToken = $this->app['session.store']->token();
        $saveUrl = $url.'?payload_upload_id='.$payloadUploadId;

        return $this->call($method, $saveUrl, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrfToken,
        ]);
    }

    private function largePngDataUri(int $textBytes): string
    {
        return $this->pngDataUri(str_repeat('x', $textBytes));
    }

    private function pngDataUri(string $text, int $width = 1, int $height = 1): string
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', \strlen($data))
                .$type
                .$data
                .pack('N', crc32($type.$data));
        };
        $png = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNC5', $width, $height, 8, 6, 0, 0, 0));
        if ($text !== '') {
            $png .= $chunk('tEXt', "Comment\0".$text);
        }
        $scanline = "\x00".str_repeat("\x00", $width * 4);
        $imageData = str_repeat($scanline, $height);
        $png .= $chunk('IDAT', gzcompress($imageData)).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function membershipIdFor(User $user, string $organizationId): string
    {
        $membershipId = DB::connection('core')->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->getAuthIdentifier())
            ->value('id');
        $this->assertIsString($membershipId);

        return $membershipId;
    }

    private function prepareLetterDatabase(): void
    {
        $connection = config('database.connections.letter');
        $connection['driver'] = 'sqlite';
        $connection['url'] = null;
        $connection['database'] = ':memory:';
        unset($connection['host']);
        $connection['port'] = null;
        $connection['username'] = null;
        $connection['password'] = null;
        $connection['options'] = [];
        $connection['foreign_key_constraints'] = true;
        config(['database.connections.letter' => $connection]);
        DB::purge('letter');

        $schema = Schema::connection('letter');
        $schema->create('letter_type_categories', function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('id', 40);
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->primary(['organization_id', 'id']);
        });
        $schema->create('letter_types', function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('id', 60);
            $table->string('category_id', 40);
            $table->string('name', 160);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->primary(['organization_id', 'id']);
            $table->index(['organization_id', 'category_id', 'sort_order']);
            $table->foreign(['organization_id', 'category_id'])
                ->references(['organization_id', 'id'])
                ->on('letter_type_categories')
                ->cascadeOnDelete();
        });
        $schema->create('letter_templates', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('sub_organization_id', 26)->nullable();
            $table->string('scope', 24)->default('all');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 32);
            $table->string('letter_type_id', 60)->nullable();
            $table->string('tag', 80)->nullable();
            $table->string('status', 20)->default('draft');
            $table->char('created_by_user_id', 26)->nullable();
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'status', 'updated_at']);
            $table->index(['organization_id', 'category', 'status']);
            $table->index(['organization_id', 'letter_type_id', 'status'], 'letter_templates_org_type_status_index');
            $table->foreign(['organization_id', 'letter_type_id'])
                ->references(['organization_id', 'id'])
                ->on('letter_types')
                ->restrictOnDelete();
        });

        $schema->create('letter_template_versions', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('sub_organization_id', 26)->nullable();
            $table->char('template_id', 26);
            $table->unsignedInteger('version_no');
            $table->string('status', 20)->default('draft');
            $table->json('fields');
            $table->json('font_sizes')->nullable();
            $table->mediumText('header_html')->nullable();
            $table->mediumText('body_html');
            $table->mediumText('footer_html')->nullable();
            $table->char('created_by_user_id', 26)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unique(['organization_id', 'template_id', 'id']);
            $table->unique(['organization_id', 'template_id', 'version_no']);
            $table->index(['organization_id', 'template_id', 'status']);
        });

        $schema->create('letter_template_upload_chunks', function (Blueprint $table): void {
            $table->uuid('upload_id');
            $table->unsignedSmallInteger('chunk_index');
            $table->unsignedSmallInteger('chunk_count');
            $table->string('content_type', 16);
            $table->char('organization_id', 26);
            $table->char('uploaded_by_user_id', 26);
            $table->binary('chunk_data');
            $table->timestamp('created_at');
            $table->timestamp('expires_at');
            $table->primary(['upload_id', 'chunk_index']);
            $table->index('expires_at');
            $table->index(['organization_id', 'uploaded_by_user_id', 'upload_id']);
        });

        $schema->create('generated_letters', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('sub_organization_id', 26)->nullable();
            $table->char('request_id', 26)->nullable();
            $table->char('template_id', 26);
            $table->char('template_version_id', 26);
            $table->char('recipient_membership_id', 26)->nullable();
            $table->char('created_by_user_id', 26)->nullable();
            $table->string('reference_number', 320)->nullable();
            $table->string('recipient_name_snapshot')->nullable();
            $table->longText('recipient_snapshot')->nullable();
            $table->longText('field_values');
            $table->string('output_format', 20)->default('pdf');
            $table->string('rendered_document_path', 500)->nullable();
            $table->char('document_sha256', 64)->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'reference_number']);
        });

        $schema->create('letter_reference_sequences', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->string('scope_key', 64);
            $table->unsignedSmallInteger('issue_year');
            $table->unsignedBigInteger('current_value')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'scope_key', 'issue_year']);
        });

        $schema->create('letter_entity_codes', function (Blueprint $table): void {
            $table->string('entity_type', 32);
            $table->char('entity_id', 26);
            $table->string('code', 512)->unique();
            $table->timestamp('created_at')->nullable();
            $table->primary(['entity_type', 'entity_id']);
        });

        $schema->create('letter_entity_code_allocator', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('created_at')->nullable();
        });
        DB::connection('letter')->table('letter_entity_code_allocator')->insert(['id' => 1]);

        $schema->create('letter_requests', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('template_id', 26);
            $table->char('template_version_id', 26);
            $table->char('requester_user_id', 26);
            $table->char('requester_membership_id', 26);
            $table->string('recipient_name_snapshot')->nullable();
            $table->json('field_values');
            $table->mediumText('header_html_snapshot')->nullable();
            $table->mediumText('body_html_snapshot');
            $table->mediumText('footer_html_snapshot')->nullable();
            $table->string('status', 20)->default('pending');
            $table->char('generated_letter_id', 26)->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        $schema->create('letter_request_approvers', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('request_id', 26);
            $table->char('approver_user_id', 26);
            $table->char('approver_membership_id', 26)->nullable();
            $table->string('source', 32);
            $table->string('status', 20)->default('pending');
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        $schema->create('letter_member_approval_settings', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('membership_id', 26);
            $table->boolean('allow_self_approval')->default(false);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
        });

        $schema->create('audit_logs', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('sub_organization_id', 26)->nullable();
            $table->char('actor_user_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->char('subject_id', 26)->nullable();
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
        });

        $schema->create('maintenance_audits', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26)->nullable();
            $table->char('actor_user_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100);
            $table->string('subject_id', 60);
            $table->json('changes');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
        });

        $schema->create('letter_system_settings', function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('setting_key', 100);
            $table->string('setting_value', 255);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['organization_id', 'setting_key']);
        });

        $schema->create('letter_member_permission_overrides', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('membership_id', 26);
            $table->string('permission', 100);
            $table->boolean('allowed');
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'membership_id', 'permission']);
        });
    }

    private function prepareCoreDatabase(): void
    {
        DB::purge('core');
        $schema = Schema::connection('core');

        $schema->dropIfExists('memberships');
        $schema->dropIfExists('job_titles');
        $schema->dropIfExists('departments');
        $schema->dropIfExists('sub_organizations');
        $schema->dropIfExists('organization_states');
        $schema->dropIfExists('sub_organization_states');
        $schema->dropIfExists('states');
        $schema->dropIfExists('organizations');
        $schema->dropIfExists('users');

        $schema->create('users', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('status')->default('active');
            $table->boolean('is_super_admin')->default(false);
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        $schema->create('organizations', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('industry')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_internal')->default(false);
            $table->string('plan')->default('outsourcing');
            $table->string('default_locale')->default('en');
            $table->boolean('require_2fa_for_admin_hr')->default(true);
            $table->string('state_code')->nullable();
            $table->timestamps();
        });

        $schema->create('states', function (Blueprint $table): void {
            $table->string('code', 10)->primary();
            $table->string('name');
            $table->string('country_code', 2)->default('MY');
        });
        DB::connection('core')->table('states')->insert([
            ['code' => 'SGR', 'name' => 'Selangor', 'country_code' => 'MY'],
            ['code' => 'KUL', 'name' => 'Kuala Lumpur', 'country_code' => 'MY'],
        ]);

        $schema->create('organization_states', function (Blueprint $table): void {
            $table->string('organization_id', 26);
            $table->string('state_code', 10);
            $table->timestamps();
        });

        $schema->create('sub_organization_states', function (Blueprint $table): void {
            $table->string('sub_organization_id', 26);
            $table->string('state_code', 10);
            $table->timestamps();
        });

        $schema->create('memberships', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('organization_id', 26);
            $table->string('sub_organization_id', 26)->nullable();
            $table->string('department_id', 26)->nullable();
            $table->string('job_title_id', 26)->nullable();
            $table->string('user_id', 26);
            $table->string('role');
            $table->string('employee_no')->nullable();
            $table->string('job_title')->nullable();
            $table->date('join_date')->nullable();
            $table->date('probation_end_date')->nullable();
            $table->string('supervisor_membership_id', 26)->nullable();
            $table->string('manager_membership_id', 26)->nullable();
            $table->boolean('is_executive')->default(false);
            $table->string('gender', 10)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->date('last_working_date')->nullable();
            $table->string('identification_type', 20)->nullable();
            $table->string('identification_number', 100)->nullable();
            $table->text('home_address')->nullable();
            $table->string('address_line_1', 255)->nullable();
            $table->string('address_line_2', 255)->nullable();
            $table->string('address_line_3', 255)->nullable();
            $table->string('letter_person_code', 100)->nullable();
            $table->string('phone_number', 30)->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['organization_id', 'letter_person_code']);
        });

        $schema->create('sub_organizations', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('organization_id', 26);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('industry')->nullable();
            $table->string('status')->default('active');
            $table->string('plan')->default('outsourcing');
            $table->string('default_locale')->default('en');
            $table->boolean('require_2fa_for_admin_hr')->default(true);
            $table->timestamps();
        });

        $schema->create('departments', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('organization_id', 26);
            $table->string('sub_organization_id', 26)->nullable();
            $table->string('scope_id', 26);
            $table->string('name');
            $table->timestamps();
            $table->unique(['organization_id', 'scope_id', 'name']);
        });

        $schema->create('job_titles', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('organization_id', 26);
            $table->string('sub_organization_id', 26)->nullable();
            $table->string('name');
            $table->string('scope_id', 26);
            $table->timestamps();
        });
    }

    private function createOrganization(string $slug = 'letter-test-organization', bool $isInternal = true): string
    {
        $id = (string) Str::ulid();
        $now = now();

        DB::connection('core')->table('organizations')->insert([
            'id' => $id,
            'name' => 'Letter Test Organization',
            'slug' => $slug,
            'status' => 'active',
            'is_internal' => $isInternal,
            'state_code' => 'SGR',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->seedLetterCatalogForOrganization($id);

        return $id;
    }

    private function createSubOrganization(string $organizationId, string $name): string
    {
        $id = (string) Str::ulid();
        $now = now();

        DB::connection('core')->table('sub_organizations')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => $name,
            'slug' => Str::slug($name),
            'status' => 'active',
            'plan' => 'outsourcing',
            'default_locale' => 'en',
            'require_2fa_for_admin_hr' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    private function seedLetterCatalogForOrganization(string $organizationId): void
    {
        DB::connection('letter')->table('letter_type_categories')->insert([
            [
                'organization_id' => $organizationId,
                'id' => 'recruitment-onboarding',
                'name' => 'Recruitment & onboarding',
                'sort_order' => 1,
            ],
            [
                'organization_id' => $organizationId,
                'id' => 'conduct-performance',
                'name' => 'Conduct & performance',
                'sort_order' => 2,
            ],
        ]);
        DB::connection('letter')->table('letter_types')->insert([
            [
                'organization_id' => $organizationId,
                'id' => 'offer',
                'category_id' => 'recruitment-onboarding',
                'name' => 'Offer',
                'sort_order' => 1,
            ],
            [
                'organization_id' => $organizationId,
                'id' => 'warning',
                'category_id' => 'conduct-performance',
                'name' => 'Warning',
                'sort_order' => 2,
            ],
        ]);
    }

    private function giveMembership(User $user, string $organizationId, string $status = 'active', string $role = 'employee'): void
    {
        $now = now();

        DB::connection('core')->table('memberships')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'sub_organization_id' => null,
            'department_id' => null,
            'user_id' => $user->getAuthIdentifier(),
            'role' => $role,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function membershipId(User $user, string $organizationId): string
    {
        $membershipId = DB::connection('core')->table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->getAuthIdentifier())
            ->value('id');
        $this->assertNotNull($membershipId);

        return (string) $membershipId;
    }
}
