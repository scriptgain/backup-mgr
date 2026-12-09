@props(['flush' => false])
{{-- Styled table. Consumers write plain <thead>/<tbody>/<th>/<td>; cell styling
     is applied automatically. The table always fits its container (fixed layout):
     long text cells truncate with an ellipsis and get a hover tooltip, so the
     table never scrolls sideways. Plain CSS so the purged build can't strip it. --}}
<style>
    .vx-table { width: 100%; table-layout: fixed; }
    .vx-table td, .vx-table th { white-space: nowrap; }
    /* Truncate text cells to their column; leave cells holding controls alone. */
    .vx-table td:not(:has(button, form, input, select, .vx-badge)),
    .vx-table th:not(:has(button, form, input, select, .vx-badge)) { overflow: hidden; text-overflow: ellipsis; }
    /* Selection / narrow utility columns size to their control, not an equal share. */
    .vx-table th.w-10, .vx-table td.w-10 { width: 5rem; }
    /* Right-aligned trailing columns are almost always action buttons: give them
       enough fixed width for up to four icon buttons so nothing is clipped. */
    .vx-table th.text-right:last-child, .vx-table td.text-right:last-child { width: 13rem; }
    /* An actions column holding at most one small control opts out of that
       reservation, so the reading columns get the width instead. */
    .vx-table th.text-right.vx-col-sm:last-child, .vx-table td.text-right.vx-col-sm:last-child { width: 7rem; }
    /* A cell whose whole value has to be readable wraps instead of truncating.
       Nothing here scrolls sideways, so the only alternative is more rows. */
    .vx-table th.vx-cell-wrap, .vx-table td.vx-cell-wrap { white-space: normal; overflow: visible; text-overflow: clip; }
</style>
<div class="{{ $flush ? '' : 'rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden' }}">
    <table {{ $attributes->merge(['class' =>
        'vx-table w-full text-sm text-left tabular '
        . '[&_thead]:bg-slate-50 [&_thead_th]:px-4 [&_thead_th]:py-3 [&_thead_th]:font-medium [&_thead_th]:text-xs [&_thead_th]:uppercase [&_thead_th]:tracking-wide [&_thead_th]:text-slate-500 '
        . '[&_tbody_tr]:border-t [&_tbody_tr]:border-slate-100 [&_tbody_tr:hover]:bg-slate-50/60 '
        . '[&_tbody_td]:px-4 [&_tbody_td]:py-3 [&_tbody_td]:text-slate-700 [&_tbody_td]:align-middle']) }}>
        {{ $slot }}
    </table>
</div>
<script>
    // Truncated cells get the app's styled [data-tip] tooltip (handled by the
    // global delegated listener in the layout) — never the browser's native
    // title bubble, which is slow, unstyled, and can't be positioned.
    (function () {
        // Cells holding controls are never truncated by the CSS above, so a tooltip
        // on one is always wrong: it would repeat every button label in the cell as
        // one run-on string. Mirror the CSS exclusion list exactly.
        // Links stay eligible: a truncated URL still wants its tooltip.
        var CONTROLS = 'button, form, input, select, .vx-badge';

        function tag() {
            document.querySelectorAll('.vx-table td').forEach(function (td) {
                // Skip cells that already carry a rich [data-tip] tooltip.
                if (td.querySelector('[data-tip]') || td.hasAttribute('data-tip')) return;
                if (td.matches(CONTROLS) || td.querySelector(CONTROLS)) return;
                if (td.scrollWidth > td.clientWidth + 1) {
                    td.removeAttribute('title');
                    td.setAttribute('data-tip', td.textContent.trim());
                }
            });
        }
        if (document.readyState !== 'loading') tag();
        else document.addEventListener('DOMContentLoaded', tag);
        // Column widths change with the viewport: re-evaluate so cells that stop
        // being truncated lose the tip and newly-truncated ones gain it.
        var t;
        window.addEventListener('resize', function () {
            clearTimeout(t);
            t = setTimeout(function () {
                document.querySelectorAll('.vx-table td[data-tip]').forEach(function (td) {
                    if (td.scrollWidth <= td.clientWidth + 1) td.removeAttribute('data-tip');
                });
                tag();
            }, 150);
        });
    })();
</script>
