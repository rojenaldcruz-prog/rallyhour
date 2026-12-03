document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('form.reserve');
    if (!form) {
        return;
    }
    var rate = parseFloat(form.dataset.rate);
    var hoursBox = document.getElementById('hours');
    var summary = document.getElementById('booking-summary');
    var reviewButton = document.getElementById('review-button');
    var startButtons = form.querySelectorAll('input[name="start"]');

    var freeHours = {};
    startButtons.forEach(function (button) {
        freeHours[parseInt(button.dataset.hour, 10)] = true;
    });

    function hourText(hour) {
        var suffix = hour >= 12 && hour < 24 ? 'PM' : 'AM';
        var shown = hour % 12 === 0 ? 12 : hour % 12;
        return shown + ' ' + suffix;
    }

    function peso(amount) {
        return '₱' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function update() {
        var chosen = form.querySelector('input[name="start"]:checked');
        if (!chosen) {
            summary.textContent = 'Pick a start time on the left.';
            if (reviewButton) { reviewButton.disabled = true; }
            return;
        }
        var startHour = parseInt(chosen.dataset.hour, 10);

        var freeInARow = 0;
        while (freeInARow < parseInt(form.dataset.maxHours, 10) && freeHours[startHour + freeInARow]) {
            freeInARow++;
        }

        hoursBox.querySelectorAll('option').forEach(function (option) {
            option.disabled = parseInt(option.value, 10) > freeInARow;
        });
        if (parseInt(hoursBox.value, 10) > freeInARow) {
            hoursBox.value = String(freeInARow);
        }

        var hourCount = parseInt(hoursBox.value, 10);
        summary.innerHTML = '';
        var timeLine = document.createElement('b');
        timeLine.textContent = hourText(startHour) + ' - ' + hourText(startHour + hourCount);
        var priceLine = document.createElement('span');
        priceLine.textContent = hourCount + ' hour' + (hourCount === 1 ? '' : 's');
        if (!isNaN(rate)) {
            priceLine.textContent += ' · ' + peso(hourCount * rate);
        }
        summary.appendChild(timeLine);
        summary.appendChild(priceLine);
        if (freeInARow < parseInt(form.dataset.maxHours, 10)) {
            var note = document.createElement('small');
            note.textContent = 'Up to ' + freeInARow + ' hour' + (freeInARow === 1 ? '' : 's') + ' free from this time.';
            summary.appendChild(note);
        }
        if (reviewButton) { reviewButton.disabled = false; }

        startButtons.forEach(function (button) {
            var hour = parseInt(button.dataset.hour, 10);
            button.closest('.slot').classList.toggle('is-picked', hour >= startHour && hour < startHour + hourCount);
        });
    }

    startButtons.forEach(function (button) {
        button.addEventListener('change', update);
    });
    hoursBox.addEventListener('change', update);
    update();
});
