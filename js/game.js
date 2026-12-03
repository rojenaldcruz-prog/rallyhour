document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('.join-form');
    if (!form) {
        return;
    }
    var spotsBox = document.getElementById('spots');
    var totalLine = document.getElementById('join-total');
    var guestHelp = form.querySelector('.guest-help');
    var fee = parseFloat(form.dataset.fee);

    function peso(amount) {
        return '₱' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function update() {
        var spots = parseInt(spotsBox.value, 10);

        form.querySelectorAll('.guest-field').forEach(function (field) {
            field.hidden = parseInt(field.dataset.guest, 10) >= spots;
        });
        if (guestHelp) {
            guestHelp.hidden = true;
        }

        totalLine.textContent = peso(spots * fee) + ' to pay at the venue';
    }

    spotsBox.addEventListener('change', update);
    update();
});
