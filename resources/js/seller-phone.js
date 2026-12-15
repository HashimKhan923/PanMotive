/*
 * Seller portal tables on phones: label every cell with its column heading so the phone CSS
 * (resources/css/seller-phone.css) can show each row as a card. Runs again when Livewire swaps rows.
 */
const done = new WeakSet();

function labelTable(table) {
    const heads = [];
    table.querySelectorAll('thead tr:last-child th, thead tr:last-child td').forEach((th) => {
        const span = Number(th.getAttribute('colspan') || 1);
        const text = (th.innerText || th.textContent || '').replace(/\s+/g, ' ').trim();
        for (let i = 0; i < span; i++) heads.push(text);
    });
    if (!heads.length) return;
    table.classList.add('pm-stack');

    table.querySelectorAll('tbody > tr, tfoot > tr').forEach((tr) => {
        let col = 0;
        let hasCheck = false;
        [...tr.children].forEach((td) => {
            const span = Number(td.getAttribute('colspan') || 1);
            if (span === 1) td.setAttribute('data-label', heads[col] ?? '');
            col += span;

            const controls = td.querySelectorAll('input, select, textarea, button, a');
            const onlyCheckbox = controls.length === 1 && controls[0].matches('input[type=checkbox]') && !td.innerText.trim();
            const text = (td.innerText || '').trim();
            td.classList.toggle('pm-check', onlyCheckbox);
            td.classList.toggle('pm-blank', !onlyCheckbox && !text && !td.querySelector('img, svg, input, select, textarea, button, a, form, [x-data]'));
            td.classList.toggle('pm-actions', !onlyCheckbox && !(heads[col - span] ?? '') && td.querySelector('button, a, form') !== null);
            td.classList.toggle('pm-wide', !onlyCheckbox && (td.querySelector('img, textarea') !== null || text.length > 26));
            hasCheck ||= onlyCheckbox;
        });
        tr.classList.toggle('pm-has-check', hasCheck);
        // Lots of short values (views, orders, fees…): three across keeps the card short.
        const short = [...tr.children].filter((td) => !td.matches('.pm-wide, .pm-check, .pm-blank, .pm-actions, [colspan]')).length;
        tr.classList.toggle('pm-3', short >= 5);
    });
    done.add(table);
}

function run() {
    if (!document.body.classList.contains('pm-seller')) return;
    document.querySelectorAll('main table:not([data-keep])').forEach(labelTable);
}

export function initSellerPhone() {
    if (!document.body?.classList.contains('pm-seller')) return;
    run();
    let t;
    new MutationObserver(() => {
        clearTimeout(t);
        t = setTimeout(run, 60);
    }).observe(document.querySelector('main') || document.body, { childList: true, subtree: true });
}
