import pbChart from "./pbChart.js";
window.pbChart = pbChart;

const clipboard = new ClipboardJS('.copy-to-clipboard');

clipboard.on('success', (event) => {
    // ClipboardJS selects the target to run execCommand('copy'); clear the
    // highlight once the copy has completed.
    event.clearSelection?.();

    if (! event.trigger?.hasAttribute('data-copy-notify') || ! window.FilamentNotification) {
        return;
    }

    new window.FilamentNotification()
        .title('Copied to clipboard')
        .success()
        .send();
});

window.copyToClipboard = function (id) {
    document.getElementById(id).select();
    document.execCommand('copy');
}

/**
 * On a touch screen a drag starts only after a long press.
 *
 * Without the delay, a finger that scrolls the dashboard over a card drags
 * the card. Filament's `x-sortable` directive takes no options, so this sets
 * defaults on `Sortable.create`, which the directive calls. Mouse drags start
 * at once, as before. If the finger moves during the long press, Sortable
 * cancels the drag and the page scrolls.
 */
const TOUCH_DRAG_DELAY_MS = 300;

function delaySortableTouchDrags() {
    const Sortable = window.Sortable;

    if (! Sortable || Sortable.pbTouchDelay) {
        return;
    }

    const create = Sortable.create;

    Sortable.create = (el, options = {}) => create.call(Sortable, el, {
        delay: TOUCH_DRAG_DELAY_MS,
        delayOnTouchOnly: true,
        ...options,
    });
    Sortable.pbTouchDelay = true;
}

// Patch now if Filament has set `window.Sortable`. Otherwise patch at
// `alpine:init`, before Alpine runs the `x-sortable` directives.
delaySortableTouchDrags();
document.addEventListener('alpine:init', delaySortableTouchDrags);
