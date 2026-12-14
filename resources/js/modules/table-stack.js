// Dashboard tables on phones: each row becomes a small card with "Label: value" lines
// instead of a wide table that hides most columns off-screen. Labels come from the header.
document.querySelectorAll('table.table-clean').forEach((table) => {
    const heads = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent.trim());
    if (!heads.length) return;
    table.querySelectorAll('tbody tr').forEach((tr) => {
        let col = 0;
        Array.from(tr.children).forEach((cell) => {
            if (!cell.hasAttribute('data-label') && cell.colSpan === 1 && heads[col]) cell.dataset.label = heads[col];
            col += cell.colSpan || 1;
        });
    });
    table.classList.add('stack-sm');
});
