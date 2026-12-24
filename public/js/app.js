// Safe Cart: tiny helpers only (copy transaction link).

function copyTransactionLink() {
    var input = document.getElementById('transactionLink');
    if (!input) return;
    input.select();
    input.setSelectionRange(0, 99999);
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(input.value);
    } else {
        document.execCommand('copy');
    }
    var btn = document.getElementById('copyLinkBtn');
    if (btn) {
        var old = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(function () { btn.textContent = old; }, 1500);
    }
}

// Confirm before destructive / important actions (forms with data-confirm).
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form.hasAttribute('data-confirm')) {
        if (!window.confirm(form.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    }
});

// Sidebar is revealed on hover by CSS; clicking toggles it on touch devices.
document.addEventListener('DOMContentLoaded', function () {
    var layer = document.getElementById('scSidebarLayer');
    var toggle = document.getElementById('scMenuToggle');
    var sidebar = document.getElementById('scSidebar');
    if (!layer || !toggle || !sidebar) return;

    function setOpen(open) {
        layer.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    toggle.addEventListener('click', function (event) {
        event.stopPropagation();
        setOpen(!layer.classList.contains('is-open'));
    });

    document.addEventListener('click', function (event) {
        if (layer.classList.contains('is-open')
            && !sidebar.contains(event.target)
            && !toggle.contains(event.target)) {
            setOpen(false);
        }
    });

    sidebar.addEventListener('click', function (event) {
        if (event.target.closest('a')) setOpen(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setOpen(false);
    });
});

// Checkout: show the form area for the selected local payment method.
document.addEventListener('DOMContentLoaded', function () {
    var radios = document.querySelectorAll('input[name="method"]');
    var panels = document.querySelectorAll('.sc-method-panel');
    if (!radios.length || !panels.length) return;

    function updatePanels() {
        var selected = document.querySelector('input[name="method"]:checked');
        var method = selected ? selected.value : '';
        panels.forEach(function (panel) {
            panel.classList.toggle('is-active', panel.getAttribute('data-method') === method);
        });
    }

    radios.forEach(function (radio) {
        radio.addEventListener('change', updatePanels);
    });
    updatePanels();
});
