/**
 * Books Module
 *
 * Handles catalogue search suggestions and the reservation confirmation modal.
 */

var reserveFormToSubmit = null;

document.addEventListener('DOMContentLoaded', function () {
    initSearchSuggestions();
    initReserveModal();
});

function initSearchSuggestions() {
    var input = document.getElementById('keyword');
    var select = document.getElementById('search_by');
    var list = document.getElementById('suggestionList');

    if (!input || !select || !list) {
        return;
    }

    var endpoint = input.getAttribute('data-suggestions-url') || '/TWT6223_Project/books/search_suggestions.php';
    var timer = null;

    input.addEventListener('input', function () {
        clearTimeout(timer);

        var keyword = input.value.trim();
        if (keyword === '') {
            hideSuggestions(list);
            return;
        }

        timer = setTimeout(function () {
            loadSuggestions(endpoint, keyword, select.value, list, input);
        }, 220);
    });

    select.addEventListener('change', function () {
        if (input.value.trim() !== '') {
            loadSuggestions(endpoint, input.value.trim(), select.value, list, input);
        }
    });

    document.addEventListener('click', function (event) {
        if (!list.contains(event.target) && event.target !== input) {
            hideSuggestions(list);
        }
    });
}

function loadSuggestions(endpoint, keyword, searchBy, list, input) {
    var url = endpoint + '?q=' + encodeURIComponent(keyword) + '&search_by=' + encodeURIComponent(searchBy);

    fetch(url)
        .then(function (response) {
            if (!response.ok) {
                throw new Error('Suggestion request failed');
            }
            return response.json();
        })
        .then(function (data) {
            renderSuggestions(data.suggestions || [], list, input);
        })
        .catch(function () {
            renderNoSuggestions(list, 'Suggestions are unavailable right now.');
        });
}

function renderSuggestions(suggestions, list, input) {
    list.innerHTML = '';

    if (suggestions.length === 0) {
        renderNoSuggestions(list, 'No matching suggestions');
        return;
    }

    suggestions.forEach(function (item) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'suggestion-item';
        button.setAttribute('role', 'option');

        var label = document.createElement('span');
        label.className = 'suggestion-text';
        label.textContent = item.label;

        var type = document.createElement('span');
        type.className = 'suggestion-type';
        type.textContent = item.type;

        button.appendChild(label);
        button.appendChild(type);

        button.addEventListener('click', function () {
            input.value = item.value;
            hideSuggestions(list);
            input.focus();
        });

        list.appendChild(button);
    });

    list.classList.add('active');
}

function renderNoSuggestions(list, message) {
    list.innerHTML = '';

    var item = document.createElement('div');
    item.className = 'suggestion-empty';
    item.textContent = message;
    list.appendChild(item);
    list.classList.add('active');
}

function hideSuggestions(list) {
    list.innerHTML = '';
    list.classList.remove('active');
}

function initReserveModal() {
    var reserveForm = document.getElementById('reserveForm');
    if (!reserveForm) {
        return;
    }

    reserveForm.addEventListener('submit', function (event) {
        if (reserveForm.getAttribute('data-confirmed') === 'yes') {
            return;
        }

        event.preventDefault();
        reserveFormToSubmit = reserveForm;
        openReserveModal();
    });
}

function openReserveModal() {
    var modal = document.getElementById('reserveModal');
    if (modal) {
        modal.classList.add('active');
    }
}

function closeReserveModal() {
    var modal = document.getElementById('reserveModal');
    if (modal) {
        modal.classList.remove('active');
    }
}

function confirmReserve() {
    if (!reserveFormToSubmit) {
        return;
    }

    reserveFormToSubmit.setAttribute('data-confirmed', 'yes');
    reserveFormToSubmit.submit();
}

document.addEventListener('DOMContentLoaded', function () {
    var reserveModal = document.getElementById('reserveModal');
    if (reserveModal) {
        reserveModal.addEventListener('click', function (event) {
            if (event.target === reserveModal) {
                closeReserveModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeReserveModal();
        }
    });
});
