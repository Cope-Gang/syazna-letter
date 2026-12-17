import { paginateTableAcrossPages } from './letter-table-pagination.js';

const blockTags = new Set(['div', 'p', 'h1', 'h2', 'h3', 'h4', 'ol', 'ul', 'table', 'blockquote', 'hr']);

const createTextFragment = (source, textNodes, start, end) => {
    if (source.nodeType === Node.TEXT_NODE) {
        return document.createTextNode((source.textContent ?? '').slice(start, end));
    }

    const findTextPosition = (target) => {
        let offset = 0;
        for (const textNode of textNodes) {
            const length = textNode.textContent?.length ?? 0;
            if (target <= offset + length) {
                return { node: textNode, offset: target - offset };
            }
            offset += length;
        }

        const lastNode = textNodes[textNodes.length - 1];
        return { node: lastNode, offset: lastNode.textContent?.length ?? 0 };
    };
    const range = document.createRange();
    const rangeStart = findTextPosition(start);
    const rangeEnd = findTextPosition(end);
    range.setStart(rangeStart.node, rangeStart.offset);
    range.setEnd(rangeEnd.node, rangeEnd.offset);

    const wrapper = source.cloneNode(false);
    const fragment = range.cloneContents();
    const startingListItem = rangeStart.node.parentElement?.closest('li');
    if (start > 0 && startingListItem instanceof HTMLLIElement) {
        const continuationNumbers = new Set();
        for (let item = startingListItem; item instanceof HTMLLIElement; item = item.parentElement?.closest('li')) {
            if (source instanceof Element && item !== source && !source.contains(item)) {
                break;
            }
            const number = item.getAttribute('data-letter-list-number');
            if (number) {
                continuationNumbers.add(number);
            }
        }

        const fragmentItems = [
            ...(wrapper instanceof HTMLLIElement ? [wrapper] : []),
            ...fragment.querySelectorAll('li[data-letter-list-number]'),
        ];
        fragmentItems.forEach((item) => {
            if (continuationNumbers.has(item.getAttribute('data-letter-list-number'))) {
                item.setAttribute('data-letter-list-continuation', 'true');
            }
        });
    }
    wrapper.append(fragment);

    return wrapper;
};

const getTextNodes = (source) => {
    if (source.nodeType === Node.TEXT_NODE) {
        return [source];
    }

    const walker = document.createTreeWalker(source, NodeFilter.SHOW_TEXT);
    const textNodes = [];
    while (walker.nextNode()) {
        textNodes.push(walker.currentNode);
    }

    return textNodes;
};

export const paginateContentNodes = (sourceNodes, startPage, createNextPage) => {
    let currentPage = startPage;

    const wrapNode = (node, wrappers) => {
        let wrappedNode = node;
        [...wrappers].reverse().forEach((wrapper) => {
            const parent = wrapper.cloneNode(false);
            parent.append(wrappedNode);
            wrappedNode = parent;
        });

        return wrappedNode;
    };

    const paginateTextNode = (source, startAtPage, wrappers) => {
        const textNodes = getTextNodes(source);
        const fullText = source.textContent ?? '';
        let offset = 0;
        let activePage = startAtPage;

        while (offset < fullText.length) {
            const body = activePage.body;
            let low = offset + 1;
            let high = fullText.length;
            let bestFit = offset;

            while (low <= high) {
                const end = Math.floor((low + high) / 2);
                const candidate = wrapNode(createTextFragment(source, textNodes, offset, end), wrappers);
                body.append(candidate);
                const fits = body.scrollHeight <= body.clientHeight + 1;
                candidate.remove();
                if (fits) {
                    bestFit = end;
                    low = end + 1;
                } else {
                    high = end - 1;
                }
            }

            if (bestFit === offset) {
                if (body.childNodes.length > 0) {
                    activePage = createNextPage();
                    continue;
                }
                bestFit = Math.min(fullText.length, offset + 1);
            } else if (bestFit < fullText.length) {
                let wordBoundary = bestFit;
                while (wordBoundary > offset
                    && !/\s/.test(fullText[wordBoundary - 1])
                    && !(/[.!?]/.test(fullText[wordBoundary - 1])
                        && fullText[wordBoundary] !== undefined
                        && !/\s/.test(fullText[wordBoundary]))) {
                    wordBoundary -= 1;
                }
                if (wordBoundary > offset) {
                    bestFit = wordBoundary;
                }
            }

            body.append(wrapNode(createTextFragment(source, textNodes, offset, bestFit), wrappers));
            offset = bestFit;
            if (offset < fullText.length) {
                activePage = createNextPage();
            }
        }

        return activePage;
    };

    const cloneList = (sourceList, itemIndex) => {
        const list = sourceList.cloneNode(false);
        if (list instanceof HTMLOListElement && itemIndex > 0) {
            const firstNumber = Number.parseInt(sourceList.getAttribute('start') ?? '1', 10);
            list.setAttribute('start', String((Number.isInteger(firstNumber) ? firstNumber : 1) + itemIndex));
        }

        return list;
    };

    const listOverflows = () => currentPage.body.scrollHeight > currentPage.body.clientHeight + 1;

    const pageHasContent = () => {
        if ((currentPage.body.textContent ?? '').trim() !== '') {
            return true;
        }

        return currentPage.body.querySelector('img, table, hr') !== null;
    };

    const paginateItemContent = (sourceItem, itemIndex, initialList, createList) => {
        let currentList = initialList;
        let fragment = sourceItem.cloneNode(false);
        currentList.append(fragment);
        let fragmentHasContent = false;

        const startContinuationFragment = () => {
            const continuesItem = fragmentHasContent;
            if (!continuesItem) {
                fragment.remove();
            }
            currentList = createList(true, itemIndex);
            fragment = sourceItem.cloneNode(false);
            if (continuesItem) {
                fragment.setAttribute('data-letter-list-continuation', 'true');
            }
            currentList.append(fragment);
            fragmentHasContent = false;
        };

        const appendNode = (sourceNode) => {
            if (sourceNode instanceof HTMLOListElement || sourceNode instanceof HTMLUListElement) {
                paginateListItems(sourceNode, (isContinuation, nestedItemIndex) => {
                    if (isContinuation) {
                        startContinuationFragment();
                    }
                    const nestedList = cloneList(sourceNode, nestedItemIndex);
                    fragment.append(nestedList);
                    fragmentHasContent = true;

                    return nestedList;
                });

                return;
            }

            const node = sourceNode.cloneNode(true);
            fragment.append(node);
            if (!listOverflows()) {
                fragmentHasContent = true;

                return;
            }

            node.remove();
            if (fragmentHasContent || pageHasContent()) {
                startContinuationFragment();
                fragment.append(node);
                if (!listOverflows()) {
                    fragmentHasContent = true;

                    return;
                }
                node.remove();
            }

            fragment.append(node);
            fragmentHasContent = true;
        };

        [...sourceItem.childNodes].forEach((sourceNode) => {
            if (sourceNode.nodeType === Node.TEXT_NODE && !(sourceNode.textContent ?? '').trim()) {
                return;
            }

            appendNode(sourceNode);
        });

        return currentList;
    };

    const paginateListItems = (sourceList, createList) => {
        const items = [...sourceList.children].filter((child) => child instanceof HTMLLIElement);
        if (items.length === 0) {
            return;
        }

        const createdLists = [];
        const mountList = (isContinuation, itemIndex) => {
            const created = createList(isContinuation, itemIndex);
            createdLists.push(created);

            return created;
        };

        let list = mountList(false, 0);
        items.forEach((sourceItem, itemIndex) => {
            const item = sourceItem.cloneNode(true);
            list.append(item);
            if (!listOverflows()) {
                return;
            }

            item.remove();
            list = paginateItemContent(sourceItem, itemIndex, list, mountList);
        });

        createdLists.forEach((created) => {
            if (![...created.children].some((child) => child instanceof HTMLLIElement)) {
                created.remove();
            }
        });
    };

    const paginateList = (sourceList, wrappers) => {
        const directChildren = [...sourceList.children];
        const hasUnsupportedChild = directChildren.some((child) => (
            !(child instanceof HTMLLIElement)
            && !(child instanceof HTMLOListElement)
            && !(child instanceof HTMLUListElement)
        ));
        if (hasUnsupportedChild) {
            return null;
        }

        if (directChildren.some((child) => (
            child instanceof HTMLOListElement || child instanceof HTMLUListElement
        ))) {
            const normalizedList = sourceList.cloneNode(false);
            let previousItem = null;
            for (const child of directChildren) {
                if (child instanceof HTMLLIElement) {
                    previousItem = child.cloneNode(true);
                    normalizedList.append(previousItem);
                    continue;
                }
                if (!previousItem) {
                    return null;
                }
                previousItem.append(child.cloneNode(true));
            }

            return paginateList(normalizedList, wrappers);
        }

        if (directChildren.length === 0) {
            return null;
        }

        paginateListItems(sourceList, (isContinuation, itemIndex) => {
            if (isContinuation) {
                currentPage = createNextPage();
            }
            const list = cloneList(sourceList, itemIndex);
            const listMount = wrapNode(list, wrappers);
            currentPage.body.append(listMount);

            return list;
        });

        return currentPage;
    };

    const appendNodeToPages = (sourceNode, wrappers = []) => {
        if (sourceNode instanceof HTMLDivElement
            && [...sourceNode.children].some((child) => blockTags.has(child.tagName.toLowerCase()))) {
            [...sourceNode.childNodes].forEach((child) => {
                appendNodeToPages(child, [...wrappers, sourceNode]);
            });
            return;
        }

        if (sourceNode instanceof HTMLOListElement || sourceNode instanceof HTMLUListElement) {
            const listPage = paginateList(sourceNode, wrappers);
            if (listPage !== null) {
                currentPage = listPage;
                return;
            }
        }

        const body = currentPage.body;
        const candidate = wrapNode(sourceNode.cloneNode(true), wrappers);
        body.append(candidate);
        if (body.scrollHeight <= body.clientHeight + 1) {
            return;
        }

        candidate.remove();
        if (body.childNodes.length > 0) {
            const existingChildren = [...body.childNodes];
            body.replaceChildren(candidate);
            const fitsOnEmptyPage = body.scrollHeight <= body.clientHeight + 1;
            body.replaceChildren(...existingChildren);
            if (fitsOnEmptyPage) {
                currentPage = createNextPage();
                currentPage.body.append(wrapNode(sourceNode.cloneNode(true), wrappers));
                return;
            }
        }

        if (sourceNode instanceof HTMLTableElement && sourceNode.rows.length > 0) {
            const tablePage = paginateTableAcrossPages(
                sourceNode,
                currentPage,
                createNextPage,
                (page) => page.body,
                (table, page) => {
                    const mount = wrapNode(table, wrappers);
                    page.body.append(mount);
                    return mount;
                },
            );
            if (tablePage !== null) {
                currentPage = tablePage;
                return;
            }
        }

        if ((sourceNode.textContent ?? '').length > 0) {
            currentPage = paginateTextNode(sourceNode, currentPage, wrappers);
            return;
        }

        if (body.childNodes.length > 0) {
            currentPage = createNextPage();
        }
        currentPage.body.append(wrapNode(sourceNode.cloneNode(true), wrappers));
    };

    [...sourceNodes].forEach((sourceNode) => appendNodeToPages(sourceNode));
    return currentPage;
};
