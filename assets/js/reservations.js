/**
 * Reservations Module - Client-Side Behaviour
 *
 * Handles:
 *  1. Opening and closing the cancel reservation confirmation modal.
 *  2. Search autocomplete suggestions for the My Reservations search box.
 */

// ============================================================
// 1. Cancel Reservation Modal
// ============================================================

/**
 * Open the cancel confirmation modal.
 *
 * @param {number} reservationId - The ID of the reservation to cancel.
 * @param {string} bookTitle     - The title of the book (shown in the message).
 * @param {string} status        - Current status: 'Pending' or 'Approved'.
 */
function openCancelModal(reservationId, bookTitle, status) {
    document.getElementById('cancelReservationId').value = reservationId;

    var message = 'Are you sure you want to cancel your reservation for <strong>"' + bookTitle + '"</strong>?';
    if (status === 'Approved') {
        message += '<br><br><strong>Note:</strong> Since this reservation is already approved, cancelling it will release the reserved copy back to the available pool.';
    }
    document.getElementById('cancelModalMessage').innerHTML = message;

    document.getElementById('cancelModal').classList.add('active');
}

/**
 * Close the cancel confirmation modal without doing anything.
 */
function closeCancelModal() {
    document.getElementById('cancelModal').classList.remove('active');
    document.getElementById('cancelReservationId').value = '';
}

// ============================================================
// 2. Search Autocomplete Suggestions (My Reservations page)
// ============================================================

/**
 * Simple HTML-escape helper to prevent XSS in suggestion rendering.
 * @param {string} str - Untrusted string.
 * @returns {string} Escaped HTML.
 */
function escapeHTML(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', function () {

    // --- Cancel modal: close when clicking outside the dialog ---
    var cancelOverlay = document.getElementById('cancelModal');
    if (cancelOverlay) {
        cancelOverlay.addEventListener('click', function (event) {
            if (event.target === cancelOverlay) {
                closeCancelModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeCancelModal();
        }
    });

    // --- Reservation search suggestions ---
    var searchInput  = document.getElementById('userReservationSearch');
    var suggestions  = document.getElementById('userReservationSuggestions');
    var searchForm   = searchInput ? searchInput.closest('form') : null;
    var debounceTimer = null;

    if (searchInput && suggestions) {

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            var query = searchInput.value.trim();

            if (query.length < 2) {
                suggestions.classList.remove('active');
                suggestions.innerHTML = '';
                return;
            }

            debounceTimer = setTimeout(function () {
                fetch('/TWT6223_Project/reservations/reservation_suggestions.php?q=' + encodeURIComponent(query))
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        suggestions.innerHTML = '';

                        if (!Array.isArray(data) || data.length === 0) {
                            suggestions.innerHTML = '<div class="suggestion-empty">No matching reservations found.</div>';
                            suggestions.classList.add('active');
                            return;
                        }

                        data.forEach(function (item) {
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'suggestion-item';
                            btn.innerHTML =
                                '<span class="suggestion-text">' + escapeHTML(item.text) + '</span>' +
                                '<span class="suggestion-type">' + escapeHTML(item.status) + '</span>';

                            btn.addEventListener('click', function () {
                                // Fill the search input with the book title
                                searchInput.value = item.book_title;
                                suggestions.classList.remove('active');
                                suggestions.innerHTML = '';
                                // Auto-submit the form to apply the search
                                if (searchForm) {
                                    searchForm.submit();
                                }
                            });

                            suggestions.appendChild(btn);
                        });

                        suggestions.classList.add('active');
                    })
                    .catch(function () {
                        suggestions.innerHTML = '';
                        suggestions.classList.remove('active');
                    });
            }, 250);
        });

        // Hide suggestions when clicking outside the search area
        document.addEventListener('click', function (e) {
            if (!searchInput.contains(e.target) && !suggestions.contains(e.target)) {
                suggestions.classList.remove('active');
            }
        });

        // Hide suggestions on Escape key
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                suggestions.classList.remove('active');
                suggestions.innerHTML = '';
            }
        });
    }

});
