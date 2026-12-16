export const paginateTableAcrossPages = (sourceTable, startPage, createNextPage, getBody, appendTable) => {
    const rows = [...sourceTable.rows].filter((row) => row.closest('thead, tfoot') === null);
    if (rows.length === 0) {
        return null;
    }

    let currentPage = startPage;
    let currentTableState;

    const createTableState = (isFirstPage) => {
        const body = getBody(currentPage);
        const hasPriorContent = body.childNodes.length > 0;
        const table = sourceTable.cloneNode(false);
        const sections = new Map();
        let fallbackSection = null;

        [...sourceTable.children].forEach((child) => {
            const tagName = child.tagName.toLowerCase();
            if (tagName === 'caption') {
                if (isFirstPage) {
                    table.append(child.cloneNode(true));
                }
                return;
            }

            if (tagName === 'tfoot') {
                return;
            }

            if (tagName === 'tbody') {
                const section = child.cloneNode(false);
                table.append(section);
                sections.set(child, section);
                fallbackSection ??= section;
                return;
            }

            table.append(child.cloneNode(true));
        });

        if (fallbackSection === null) {
            fallbackSection = document.createElement('tbody');
            table.append(fallbackSection);
        }

        const mount = appendTable(table, currentPage);

        return { body, hasPriorContent, mount, sections, table, fallbackSection, rowCount: 0 };
    };

    const newTableState = (isFirstPage) => {
        currentTableState = createTableState(isFirstPage);
    };
    const overflows = (state) => state.body.scrollHeight > state.body.clientHeight + 1;
    const splitOversizedRow = (sourceRow, currentRow) => {
        const columnCount = sourceTable.rows[0]?.cells.length ?? 0;
        const sourceCells = [...sourceRow.cells];
        const hasFooter = [...sourceTable.children].some((child) => child.tagName.toLowerCase() === 'tfoot');
        const hasSpannedCells = [...sourceTable.rows].some((row) => (
            [...row.cells].some((cell) => cell.colSpan > 1 || cell.rowSpan > 1)
        ));
        if (hasFooter || columnCount === 0 || sourceCells.length !== columnCount || hasSpannedCells) {
            return false;
        }

        const rowHeight = currentRow.getBoundingClientRect().height;
        const availableHeight = currentTableState.body.clientHeight
            - (currentTableState.body.scrollHeight - rowHeight);
        const fragmentHeight = Math.floor(availableHeight - 1);
        if (fragmentHeight < 1 || rowHeight <= fragmentHeight) {
            return false;
        }

        currentRow.remove();
        const sourceSection = sourceRow.parentElement;
        const appendFragment = (offset, height, isContinuation) => {
            if (isContinuation) {
                currentPage = createNextPage();
                newTableState(false);
            }

            const section = currentTableState.sections.get(sourceSection) ?? currentTableState.fallbackSection;
            const fragmentRow = sourceRow.cloneNode(false);
            fragmentRow.dataset.letterTableRowFragment = 'true';
            fragmentRow.style.display = 'grid';
            fragmentRow.style.gridTemplateColumns = `repeat(${columnCount}, minmax(0, 1fr))`;
            fragmentRow.style.height = `${height}px`;
            if (isContinuation) {
                fragmentRow.setAttribute('aria-hidden', 'true');
            }

            sourceCells.forEach((sourceCell) => {
                const cell = sourceCell.cloneNode(false);
                cell.style.display = 'block';
                cell.style.boxSizing = 'border-box';
                cell.style.height = `${height}px`;
                cell.style.overflow = 'hidden';
                const content = document.createElement('div');
                content.style.transform = `translateY(-${offset}px)`;
                content.style.width = '100%';
                [...sourceCell.childNodes].forEach((child) => content.append(child.cloneNode(true)));
                cell.append(content);
                fragmentRow.append(cell);
            });

            section.append(fragmentRow);
            currentTableState.rowCount = 1;
        };

        let offset = 0;
        while (offset < rowHeight) {
            const height = Math.min(fragmentHeight, rowHeight - offset);
            appendFragment(offset, height, offset > 0);
            offset += height;
        }
        return true;
    };

    newTableState(true);

    rows.forEach((sourceRow) => {
        let section = currentTableState.sections.get(sourceRow.parentElement) ?? currentTableState.fallbackSection;
        let row = sourceRow.cloneNode(true);
        section.append(row);

        if (overflows(currentTableState)) {
            row.remove();
            if (currentTableState.rowCount > 0 || currentTableState.hasPriorContent) {
                if (currentTableState.hasPriorContent && currentTableState.rowCount === 0) {
                    currentTableState.mount.remove();
                }

                currentPage = createNextPage();
                newTableState(false);
                section = currentTableState.sections.get(sourceRow.parentElement) ?? currentTableState.fallbackSection;
                row = sourceRow.cloneNode(true);
                section.append(row);
            } else {
                section.append(row);
            }
        }

        const splitRow = currentTableState.rowCount === 0
            && !currentTableState.hasPriorContent
            && overflows(currentTableState)
            && splitOversizedRow(sourceRow, row);

        if (!splitRow) {
            currentTableState.rowCount += 1;
        }
    });

    const footer = [...sourceTable.children].find((child) => child.tagName.toLowerCase() === 'tfoot');
    if (footer) {
        const footerFragment = footer.cloneNode(true);
        currentTableState.table.append(footerFragment);
        if (overflows(currentTableState)
            && (currentTableState.rowCount > 0 || currentTableState.hasPriorContent)) {
            footerFragment.remove();
            const lastSourceRow = rows[rows.length - 1];
            const lastPageRow = [...currentTableState.table.rows]
                .filter((row) => row.closest('thead, tfoot') === null)
                .pop();
            if (currentTableState.rowCount > 1 && lastPageRow) {
                lastPageRow.remove();
            } else if (currentTableState.hasPriorContent) {
                currentTableState.mount.remove();
            } else {
                lastPageRow?.remove();
            }

            currentPage = createNextPage();
            newTableState(false);
            if (lastSourceRow) {
                const section = currentTableState.sections.get(lastSourceRow.parentElement)
                    ?? currentTableState.fallbackSection;
                section.append(lastSourceRow.cloneNode(true));
                currentTableState.rowCount += 1;
            }
            currentTableState.table.append(footer.cloneNode(true));
        }
    }

    return currentPage;
};
