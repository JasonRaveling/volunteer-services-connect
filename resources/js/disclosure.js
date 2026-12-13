// Show/hide panels from a button: dropdown menus, the navbar toggle and accordions
// (T-032 §4, T-033 Part 3 #11, #12, #16). Styling-agnostic: the state lives in
// aria-expanded on the button, data-state="open|closed" on the panel and, unless the
// panel opts out, the panel's `hidden` attribute.
//
// Markup:
//   <button type="button" aria-expanded="false" aria-controls="user-menu" data-disclosure="dropdown">…</button>
//   <div id="user-menu" hidden>…links and form buttons…</div>
//
// data-disclosure values:
//   (empty)     plain toggle.
//   "dropdown"  + ArrowDown on the button opens and focuses the first item; Up/Down/Home/End
//               move between items; Esc closes and returns focus; a click outside or focus
//               leaving the button and panel closes it.
//   "nav"       + Esc closes and returns focus. The panel keeps no `hidden` attribute, so CSS
//               can always show it on wide screens; style it from data-state instead, e.g.
//               class="hidden data-[state=open]:block lg:flex".
//   "accordion" plain toggle. Inside an element with [data-accordion], opening one item
//               closes the others (like Bootstrap's old accordion "parent" option).
// Anything inside a panel with [data-disclosure-close] closes it and returns focus to the
// button when clicked (e.g. the theme menu items).
//
// Event on the button: `disclosure:toggle` with detail { open }.

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const panelOf = (button) => document.getElementById(button.getAttribute('aria-controls') || '');
const typeOf = (button) => button.dataset.disclosure || '';
const isOpen = (button) => button.getAttribute('aria-expanded') === 'true';
const usesHidden = (button) => typeOf(button) !== 'nav';
const itemsOf = (panel) => [...panel.querySelectorAll(FOCUSABLE)].filter((el) => !el.closest('[hidden]'));
const openDropdowns = () => [...document.querySelectorAll('[data-disclosure="dropdown"][aria-expanded="true"]')];

export function setDisclosure(button, open, { focus = false } = {}) {
    const panel = panelOf(button);
    if (!panel || isOpen(button) === open) return;

    if (open && typeOf(button) === 'accordion') {
        const group = button.closest('[data-accordion]');
        group?.querySelectorAll('[data-disclosure="accordion"][aria-expanded="true"]').forEach((other) => {
            if (other !== button && other.closest('[data-accordion]') === group) setDisclosure(other, false);
        });
    }

    button.setAttribute('aria-expanded', String(open));
    panel.dataset.state = open ? 'open' : 'closed';
    if (usesHidden(button)) panel.hidden = !open;

    if (!open && focus) button.focus();
    button.dispatchEvent(new CustomEvent('disclosure:toggle', { bubbles: true, detail: { open } }));
}

// The button whose panel contains (or which is) this element.
const ownerOf = (el) => {
    const direct = el.closest?.('[data-disclosure]');
    if (direct) return direct;
    const panel = el.closest?.('[id]');
    for (let node = panel; node; node = node.parentElement?.closest('[id]')) {
        const button = document.querySelector(`[data-disclosure][aria-controls="${CSS.escape(node.id)}"]`);
        if (button) return button;
    }
    return null;
};

const isVisible = (el) => (el.checkVisibility ? el.checkVisibility() : el.offsetParent !== null);

const init = () => {
    // Make the panel's state match the button's (e.g. a server-rendered open item).
    document.querySelectorAll('[data-disclosure]').forEach((button) => {
        const panel = panelOf(button);
        if (!panel) return;
        const open = isOpen(button);
        button.setAttribute('aria-expanded', String(open));
        panel.dataset.state = open ? 'open' : 'closed';
        if (usesHidden(button)) panel.hidden = !open;
    });
};

document.addEventListener('click', (event) => {
    // A click outside an open dropdown (including on another dropdown's button) closes
    // it, without moving focus: the user clicked somewhere else on purpose.
    openDropdowns().forEach((dropdown) => {
        if (!dropdown.contains(event.target) && !panelOf(dropdown)?.contains(event.target)) {
            setDisclosure(dropdown, false);
        }
    });

    const button = event.target.closest?.('[data-disclosure]');
    if (button) {
        setDisclosure(button, !isOpen(button));
        return;
    }

    const closer = event.target.closest?.('[data-disclosure-close]');
    const owner = closer && ownerOf(closer);
    if (owner) setDisclosure(owner, false, { focus: true });
});

document.addEventListener('keydown', (event) => {
    const button = event.target.closest?.('[data-disclosure]');
    const type = button && typeOf(button);

    if (type === 'dropdown' && event.key === 'ArrowDown') {
        event.preventDefault();
        setDisclosure(button, true);
        itemsOf(panelOf(button))[0]?.focus();
        return;
    }

    const owner = button || ownerOf(event.target);
    if (!owner || !['dropdown', 'nav'].includes(typeOf(owner)) || !isOpen(owner)) return;

    if (event.key === 'Escape' && isVisible(owner)) {
        event.preventDefault();
        setDisclosure(owner, false, { focus: true });
        return;
    }

    // Optional arrow navigation between dropdown items (Tab still works as normal).
    const panel = panelOf(owner);
    if (typeOf(owner) === 'dropdown' && panel?.contains(event.target) && ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
        const items = itemsOf(panel);
        const index = items.indexOf(event.target);
        const next = {
            ArrowDown: items[(index + 1) % items.length],
            ArrowUp: items[(index - 1 + items.length) % items.length],
            Home: items[0],
            End: items[items.length - 1],
        }[event.key];
        if (next) {
            event.preventDefault();
            next.focus();
        }
    }
});

// Focus leaving both the button and the panel closes a dropdown.
document.addEventListener('focusout', (event) => {
    const owner = ownerOf(event.target);
    if (!owner || typeOf(owner) !== 'dropdown' || !isOpen(owner)) return;
    const next = event.relatedTarget;
    // null relatedTarget: focus went to the page or browser chrome (or a click on nothing).
    if (next && (owner.contains(next) || panelOf(owner)?.contains(next))) return;
    if (next) setDisclosure(owner, false);
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
