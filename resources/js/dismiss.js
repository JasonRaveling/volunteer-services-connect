// Dismissible alerts (T-032 §4, T-033 Part 3 #6). Styling-agnostic.
//
// Markup:
//   <div role="status" data-dismissible>
//     Saved.
//     <button type="button" data-dismiss aria-label="Close">…x-mark…</button>
//   </div>
//
// The button removes its closest [data-dismissible] (or its parent element) and moves
// focus to the page's main heading, so keyboard and screen-reader users aren't left on
// a removed node. Never auto-dismiss (T-033).
// Event (bubbles from the removed element, dispatched before removal): `dismiss`.

const mainHeading = () => document.querySelector('main h1, h1') || document.getElementById('main');

document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-dismiss]');
    if (!button) return;

    const target = button.closest('[data-dismissible]') || button.parentElement;
    if (!target) return;

    event.preventDefault();
    target.dispatchEvent(new CustomEvent('dismiss', { bubbles: true }));
    target.remove();

    const heading = mainHeading();
    if (heading) {
        // tabindex -1: focusable by script, not added to the Tab order.
        if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
        heading.focus();
    }
});
