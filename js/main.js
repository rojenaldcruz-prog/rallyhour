document.documentElement.classList.remove('no-js');

document.addEventListener('DOMContentLoaded', function () {
    var menuButton = document.querySelector('.menu-button');
    var menu = document.getElementById('main-menu');
    if (menuButton && menu) {
        menuButton.hidden = false;
        menuButton.addEventListener('click', function () {
            var isOpen = menu.classList.toggle('is-open');
            menuButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.print();
        });
    });

    var chosenDay = document.querySelector('.date-strip .is-on');
    if (chosenDay) {
        var strip = chosenDay.parentElement;
        strip.scrollLeft = chosenDay.offsetLeft - strip.offsetLeft - strip.clientWidth / 2 + chosenDay.clientWidth / 2;
    }

    document.querySelectorAll('form[data-auto-send]').forEach(function (form) {
        form.querySelectorAll('select, input[type="date"]').forEach(function (field) {
            field.addEventListener('change', function () {
                form.submit();
            });
        });
    });
});
