/**
 * Admin Module - Client-Side Behaviour
 *
 * Handles:
 *  1. Delete book confirmation modal (manage_books.php)
 *  2. Add/Edit book confirmation modal (add_book.php, edit_book.php)
 *  3. Reservation action confirmation modal (manage_reservations.php)
 *  4. Book type toggle (show/hide copy fields and URL field) on add/edit book forms
 *  5. Cover image file upload preview on add/edit book forms
 */

// ============================================================
// 1. Delete Book Modal (manage_books.php)
// ============================================================

/**
 * Open the delete confirmation modal for a book.
 * @param {number} bookId    - The ID of the book to delete.
 * @param {string} bookTitle - The book title (shown in the message).
 */
function openDeleteModal(bookId, bookTitle) {
    document.getElementById('deleteBookId').value = bookId;
    document.getElementById('deleteModalMessage').innerHTML =
        'Are you sure you want to delete <strong>"' + bookTitle + '"</strong>?<br><br>' +
        'This action cannot be undone. Any historical reservation records ' +
        'for this book will also be deleted.';
    document.getElementById('deleteModal').classList.add('active');
}

/** Close the delete book modal. */
function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('active');
    document.getElementById('deleteBookId').value = '';
}

// ============================================================
// 2. Add / Edit Book Confirmation Modal (add_book.php, edit_book.php)
// ============================================================

/** Holds a reference to the form that is pending submission. */
var bookFormPendingSubmit = null;

/**
 * Validate the book form fields client-side, then show a confirmation modal.
 * @param {string} action - 'add' or 'edit'.
 */
function openBookFormModal(action) {
    var form = document.querySelector('form[method="POST"][enctype="multipart/form-data"]');
    if (!form) return;

    // --- Basic client-side validation (mirrors server rules) ---
    var titleField  = form.querySelector('#title');
    var authorField = form.querySelector('#author');
    var typeField   = form.querySelector('#type');

    var title  = titleField  ? titleField.value.trim()  : '';
    var author = authorField ? authorField.value.trim() : '';
    var type   = typeField   ? typeField.value          : 'physical';

    if (title === '') {
        alert('Please enter a book title.');
        if (titleField) titleField.focus();
        return;
    }
    if (author === '') {
        alert('Please enter an author name.');
        if (authorField) authorField.focus();
        return;
    }

    // If digital or both, online URL is required
    if (type === 'digital' || type === 'both') {
        var urlField = form.querySelector('#online_book_url');
        var url = urlField ? urlField.value.trim() : '';
        if (url === '') {
            alert('Please enter an online book URL for digital books.');
            if (urlField) urlField.focus();
            return;
        }
    }

    // Store the form reference so the confirm handler can submit it
    bookFormPendingSubmit = form;

    // Set modal title and message
    var modalTitle = document.getElementById('bookFormModalTitle');
    var modalMsg   = document.getElementById('bookFormModalMessage');
    var confirmBtn = document.getElementById('bookFormModalConfirmBtn');

    if (action === 'add') {
        if (modalTitle) modalTitle.textContent = 'Add New Book';
        if (modalMsg) modalMsg.innerHTML =
            'Are you sure you want to add <strong>"' + escapeHTML(title) + '"</strong> by ' +
            '<strong>' + escapeHTML(author) + '</strong>?';
        if (confirmBtn) {
            confirmBtn.textContent = 'Add Book';
            confirmBtn.className = 'btn btn-primary';
        }
    } else {
        if (modalTitle) modalTitle.textContent = 'Update Book';
        if (modalMsg) modalMsg.innerHTML =
            'Are you sure you want to update <strong>"' + escapeHTML(title) + '"</strong>?';
        if (confirmBtn) {
            confirmBtn.textContent = 'Save Changes';
            confirmBtn.className = 'btn btn-primary';
        }
    }

    document.getElementById('bookFormModal').classList.add('active');
}

/** Close the add/edit book confirmation modal. */
function closeBookFormModal() {
    document.getElementById('bookFormModal').classList.remove('active');
    bookFormPendingSubmit = null;
}

/** User confirmed - submit the form. */
function confirmBookForm() {
    if (bookFormPendingSubmit) {
        bookFormPendingSubmit.submit();
    }
}

// ============================================================
// 3. Reservation Action Modal (manage_reservations.php)
// ============================================================

// Maps each action to a human-readable label and button colour class
var actionConfig = {
    approve:  { title: 'Approve Reservation', btnClass: 'btn-success',  verb: 'Approve' },
    reject:   { title: 'Reject Reservation',  btnClass: 'btn-danger',   verb: 'Reject' },
    cancel:   { title: 'Cancel Reservation',  btnClass: 'btn-danger',   verb: 'Cancel' },
    claimed:  { title: 'Mark as Claimed',      btnClass: 'btn-primary',  verb: 'Mark Claimed' },
    returned: { title: 'Mark as Returned',     btnClass: 'btn-success',  verb: 'Mark Returned' },
    expired:  { title: 'Mark as Expired',      btnClass: 'btn-warning',  verb: 'Mark Expired' },
};

// Messages for each action
var actionMessages = {
    approve:  function(title) {
        return 'Approve the reservation for <strong>"' + title + '"</strong>?<br><br>' +
               'This will reduce available copies by 1 and set a 3-day pickup deadline for the user.';
    },
    reject:   function(title) {
        return 'Reject the reservation for <strong>"' + title + '"</strong>?<br><br>' +
               'The user will not be able to collect this book from this request.';
    },
    cancel:   function(title) {
        return 'Cancel the reservation for <strong>"' + title + '"</strong>?<br><br>' +
               'If the reservation was Approved, the held copy will be returned to the available pool.';
    },
    claimed:  function(title) {
        return 'Mark the reservation for <strong>"' + title + '"</strong> as Claimed?<br><br>' +
               'This confirms the user has physically collected the book.';
    },
    returned: function(title) {
        return 'Mark the reservation for <strong>"' + title + '"</strong> as Returned?<br><br>' +
               'This will add the copy back to the available pool.';
    },
    expired:  function(title) {
        return 'Mark the reservation for <strong>"' + title + '"</strong> as Expired?<br><br>' +
               'The user did not collect the book before the deadline. The copy will be released.';
    },
};

/**
 * Open the reservation action confirmation modal.
 * @param {string} action        - The action name (e.g. 'approve').
 * @param {number} reservationId - The reservation ID.
 * @param {string} bookTitle     - The book title.
 * @param {string} currentFilter - The current active status filter (preserved in POST).
 * @param {string} currentSearch - The current search query (preserved in POST).
 * @param {string} currentSort   - The current sort field (preserved in POST).
 * @param {string} currentOrder  - The current sort order (preserved in POST).
 * @param {number} currentPage   - The current page number (preserved in POST).
 */
function openResModal(action, reservationId, bookTitle, currentFilter, currentSearch, currentSort, currentOrder, currentPage) {
    var cfg = actionConfig[action] || { title: 'Confirm', btnClass: 'btn-primary', verb: 'Confirm' };

    document.getElementById('resModalTitle').textContent      = cfg.title;
    document.getElementById('resModalMessage').innerHTML      = (actionMessages[action] || function(t) { return 'Confirm action for "' + t + '"?'; })(bookTitle);
    document.getElementById('resModalAction').value           = action;
    document.getElementById('resModalReservationId').value    = reservationId;
    document.getElementById('resModalCurrentFilter').value    = currentFilter || 'all';
    document.getElementById('resModalCurrentSearch').value    = currentSearch || '';
    document.getElementById('resModalCurrentSort').value      = currentSort || 'default';
    document.getElementById('resModalCurrentOrder').value     = currentOrder || 'asc';
    document.getElementById('resModalCurrentPage').value      = currentPage || 1;

    // Update confirm button colour and label
    var confirmBtn = document.getElementById('resModalConfirmBtn');
    confirmBtn.className = 'btn ' + cfg.btnClass;
    confirmBtn.textContent = cfg.verb;

    document.getElementById('resModal').classList.add('active');
}

/** Close the reservation action modal. */
function closeResModal() {
    document.getElementById('resModal').classList.remove('active');
}

// ============================================================
// 4. Book type toggle: show/hide copy fields and URL field
// ============================================================

/**
 * Called when the book type <select> changes.
 * Shows or hides the copy fields and the online URL field accordingly.
 */
function toggleCopyFields() {
    var typeSelect   = document.getElementById('type');
    var copyFields   = document.getElementById('copyFields');
    var onlineField  = document.getElementById('onlineUrlField');

    if (!typeSelect) return;

    var selectedType = typeSelect.value;

    // Show physical copy fields if type is 'physical' or 'both'
    if (copyFields) {
        copyFields.style.display = (selectedType === 'digital') ? 'none' : 'block';
    }

    // Show online URL field if type is 'digital' or 'both'
    if (onlineField) {
        onlineField.style.display = (selectedType === 'physical') ? 'none' : 'block';
    }
}

// ============================================================
// 5. Cover image file upload preview
// ============================================================

/**
 * Shows a preview thumbnail of the selected cover image file.
 * @param {HTMLInputElement} input - The file input element.
 */
function previewCover(input) {
    var preview    = document.getElementById('coverPreviewImg');
    var previewBox = document.getElementById('coverPreviewBox');

    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) {
            if (preview) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            }
            if (previewBox) { previewBox.style.display = 'block'; }
        };
        reader.readAsDataURL(input.files[0]);
    }
}

// ============================================================
// DOMContentLoaded: initialise toggles, close-on-overlay-click, and suggestions
// ============================================================
document.addEventListener('DOMContentLoaded', function () {

    // Initialise the copy/URL field visibility on page load
    toggleCopyFields();

    // Close modals when clicking outside the dialog
    ['deleteModal', 'bookFormModal', 'resModal'].forEach(function (modalId) {
        var overlay = document.getElementById(modalId);
        if (overlay) {
            overlay.addEventListener('click', function (e) {
                if (e.target === overlay) {
                    overlay.classList.remove('active');
                }
            });
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            ['deleteModal', 'bookFormModal', 'resModal'].forEach(function (modalId) {
                var overlay = document.getElementById(modalId);
                if (overlay) {
                    overlay.classList.remove('active');
                }
            });
        }
    });

    // --- Reservation search suggestions ---
    var searchInput  = document.getElementById('reservationSearchInput');
    var suggestions  = document.getElementById('reservationSuggestions');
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
                fetch('/TWT6223_Project/admin/reservation_suggestions.php?q=' + encodeURIComponent(query))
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
                                '<span class="suggestion-type">Reservation</span>';

                            btn.addEventListener('click', function () {
                                searchInput.value = item.book_title + ' ' + item.username;
                                suggestions.classList.remove('active');
                                suggestions.innerHTML = '';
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

        // Hide suggestions when clicking outside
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

    // --- Book search suggestions (manage_books.php) ---
    var bookSearchInput  = document.getElementById('bookSearchInput');
    var bookSuggestions  = document.getElementById('bookSuggestions');
    var bookSearchForm   = bookSearchInput ? bookSearchInput.closest('form') : null;
    var bookDebounceTimer = null;

    if (bookSearchInput && bookSuggestions) {

        // When the admin types in the search box, fetch matching books
        bookSearchInput.addEventListener('input', function () {
            clearTimeout(bookDebounceTimer);
            var query = bookSearchInput.value.trim();

            // Don't search until at least 2 characters
            if (query.length < 2) {
                bookSuggestions.classList.remove('active');
                bookSuggestions.innerHTML = '';
                return;
            }

            // Debounce: wait 250ms after the last keystroke before fetching
            bookDebounceTimer = setTimeout(function () {
                fetch('/TWT6223_Project/admin/book_suggestions.php?q=' + encodeURIComponent(query))
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Server returned ' + response.status);
                        }
                        return response.json();
                    })
                    .then(function (data) {
                        bookSuggestions.innerHTML = '';

                        // No matching books found
                        if (!Array.isArray(data) || data.length === 0) {
                            bookSuggestions.innerHTML =
                                '<div class="suggestion-empty">No matching books found.</div>';
                            bookSuggestions.classList.add('active');
                            return;
                        }

                        // Build a suggestion button for each matching book
                        data.forEach(function (item) {
                            var btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'suggestion-item';

                            // Main line: "Book Title - Author"
                            // Subtitle line: category / ISBN / book type
                            btn.innerHTML =
                                '<span class="suggestion-text">' + escapeHTML(item.label) + '</span>' +
                                '<span class="suggestion-meta">' + escapeHTML(item.meta) + '</span>';

                            // When a suggestion is clicked, fill the input with the
                            // book title and auto-submit the filter form
                            btn.addEventListener('click', function () {
                                bookSearchInput.value = item.value;
                                bookSuggestions.classList.remove('active');
                                bookSuggestions.innerHTML = '';
                                if (bookSearchForm) {
                                    bookSearchForm.submit();
                                }
                            });

                            bookSuggestions.appendChild(btn);
                        });

                        bookSuggestions.classList.add('active');
                    })
                    .catch(function () {
                        // Silently clear on network or parse errors
                        bookSuggestions.innerHTML = '';
                        bookSuggestions.classList.remove('active');
                    });
            }, 250);
        });

        // Hide suggestions when clicking outside the search box or suggestion list
        document.addEventListener('click', function (e) {
            if (!bookSearchInput.contains(e.target) && !bookSuggestions.contains(e.target)) {
                bookSuggestions.classList.remove('active');
            }
        });

        // Hide suggestions on Escape key
        bookSearchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                bookSuggestions.classList.remove('active');
                bookSuggestions.innerHTML = '';
            }
        });
    }

});

/** Simple HTML-escape helper to prevent XSS in suggestion rendering */
function escapeHTML(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}
