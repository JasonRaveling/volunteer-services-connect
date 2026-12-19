// ARIA tabs with automatic activation (T-032 §4, T-033 Part 3 #15).
// Styling-agnostic: state is aria-selected on the tabs and `hidden` on the panels,
// so CSS can use e.g. aria-selected:border-b-2.
//
// Markup (only tablists marked data-tabs are handled):
//   <div role="tablist" aria-label="Email type" data-tabs>
//     <button type="button" role="tab" id="tab-boe" aria-controls="panel-boe" aria-selected="true">BOE</button>
//     <button type="button" role="tab" id="tab-ovs" aria-controls="panel-ovs" aria-selected="false">Overseers</button>
//   </div>
//   <div role="tabpanel" id="panel-boe" aria-labelledby="tab-boe" tabindex="0">…</div>
//   <div role="tabpanel" id="panel-ovs" aria-labelledby="tab-ovs" tabindex="0" hidden>…</div>
//
// Keys: Left/Right move and activate (wrapping), Home/End; Up/Down instead when
// aria-orientation="vertical". Only the selected tab is in the Tab order.
// Event on the tablist: `tabs:change` with detail { tab, panel }.

const tabsOf = (list) => [...list.querySelectorAll('[role="tab"]')].filter((tab) => tab.closest('[role="tablist"]') === list);
const panelOf = (tab) => document.getElementById(tab.getAttribute('aria-controls') || '');

export function selectTab(tab, { focus = false } = {}) {
    const list = tab.closest('[role="tablist"]');
    if (!list) return;

    tabsOf(list).forEach((other) => {
        const selected = other === tab;
        other.setAttribute('aria-selected', String(selected));
        other.tabIndex = selected ? 0 : -1;
        const panel = panelOf(other);
        if (panel) {
            panel.hidden = !selected;
            // A panel must be reachable with Tab even if it has no focusable content.
            if (!panel.hasAttribute('tabindex')) panel.tabIndex = 0;
        }
    });

    if (focus) tab.focus();
    list.dispatchEvent(new CustomEvent('tabs:change', { detail: { tab, panel: panelOf(tab) } }));
}

const init = () => {
    document.querySelectorAll('[role="tablist"][data-tabs]').forEach((list) => {
        const tabs = tabsOf(list);
        const current = tabs.find((tab) => tab.getAttribute('aria-selected') === 'true') || tabs[0];
        if (current) selectTab(current);
    });
};

document.addEventListener('click', (event) => {
    const tab = event.target.closest?.('[role="tablist"][data-tabs] [role="tab"]');
    if (tab && tab.getAttribute('aria-disabled') !== 'true') selectTab(tab);
});

document.addEventListener('keydown', (event) => {
    const tab = event.target.closest?.('[role="tablist"][data-tabs] [role="tab"]');
    if (!tab || event.altKey || event.ctrlKey || event.metaKey) return;

    const list = tab.closest('[role="tablist"]');
    const tabs = tabsOf(list).filter((t) => t.getAttribute('aria-disabled') !== 'true');
    const vertical = list.getAttribute('aria-orientation') === 'vertical';
    const index = tabs.indexOf(tab);
    const prevKey = vertical ? 'ArrowUp' : 'ArrowLeft';
    const nextKey = vertical ? 'ArrowDown' : 'ArrowRight';

    const target = {
        [prevKey]: tabs[(index - 1 + tabs.length) % tabs.length],
        [nextKey]: tabs[(index + 1) % tabs.length],
        Home: tabs[0],
        End: tabs[tabs.length - 1],
    }[event.key];

    if (target) {
        event.preventDefault();
        selectTab(target, { focus: true });
    }
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
