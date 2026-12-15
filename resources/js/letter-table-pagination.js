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

    newTableState(true);

    rows.forEach((sourceRow) => {
        let section = currentTableState.sections.get(sourceRow.parentElement) ?? currentTableState.fallbackSection;
        let row = sourceRow.cloneNode(true);
        section.append(row);

        if (currentTableState.body.scrollHeight > currentTableState.body.clientHeight + 1) {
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
            }
        }

        currentTableState.rowCount += 1;
    });

    const footer = [...sourceTable.children].find((child) => child.tagName.toLowerCase() === 'tfoot');
    if (footer) {
        currentTableState.table.append(footer.cloneNode(true));
    }

    return currentPage;
};
