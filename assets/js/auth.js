/**
 * Authentication Module - Client-Side Validation
 *
 * Provides simple form validation for login and registration pages,
 * profile page phone validation (Malaysian format), profile photo preview,
 * and profile save confirmation modal.
 */

// Wait for the DOM to be fully loaded before attaching listeners
document.addEventListener('DOMContentLoaded', function () {

    // --- Login Form Validation ---
    var loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', function (event) {
            clearErrors('loginForm');

            var email = document.getElementById('email').value.trim();
            var password = document.getElementById('password').value;
            var hasError = false;

            if (email === '') {
                showError('email', 'Please enter your email address.');
                hasError = true;
            }

            if (password === '') {
                showError('password', 'Please enter your password.');
                hasError = true;
            }

            if (hasError) {
                event.preventDefault();
            }
        });
    }

    // --- Registration Form Validation ---
    var registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', function (event) {
            clearErrors('registerForm');

            var username = document.getElementById('username').value.trim();
            var email = document.getElementById('email').value.trim();
            var password = document.getElementById('password').value;
            var confirmPassword = document.getElementById('confirm_password').value;
            var hasError = false;

            if (username === '') {
                showError('username', 'Please enter a username.');
                hasError = true;
            }

            if (email === '') {
                showError('email', 'Please enter your email address.');
                hasError = true;
            } else if (!isValidEmail(email)) {
                showError('email', 'Please enter a valid email address.');
                hasError = true;
            }

            if (password === '') {
                showError('password', 'Please enter a password.');
                hasError = true;
            } else if (password.length < 6) {
                showError('password', 'Password must be at least 6 characters long.');
                hasError = true;
            }

            if (confirmPassword === '') {
                showError('confirm_password', 'Please confirm your password.');
                hasError = true;
            } else if (password !== confirmPassword) {
                showError('confirm_password', 'Passwords do not match.');
                hasError = true;
            }

            if (hasError) {
                event.preventDefault();
            }
        });
    }

    // Profile form: validate first, then open the confirmation modal.
    var profileSaveBtn = document.getElementById('profileSaveBtn');
    if (profileSaveBtn) {
        profileSaveBtn.addEventListener('click', function () {
            // Run client-side validation first
            if (validateProfileForm()) {
                openProfileSaveModal();
            }
        });
    }

    // --- Profile Photo Preview ---
    var profilePhotoInput = document.getElementById('profile_photo');
    if (profilePhotoInput) {
        profilePhotoInput.addEventListener('change', function () {
            previewProfilePhoto(profilePhotoInput);
        });
    }

    // --- Profile Save Modal Overlay Click ---
    var profileSaveModal = document.getElementById('profileSaveModal');
    if (profileSaveModal) {
        profileSaveModal.addEventListener('click', function (event) {
            if (event.target === profileSaveModal) {
                closeProfileSaveModal();
            }
        });
    }

});

/**
 * Validates the profile form client-side before showing the confirmation modal.
 * Checks: username, email format, phone format (Malaysian).
 * @returns {boolean} True if the form passes validation.
 */
function validateProfileForm() {
    clearErrors('profileForm');

    var username = document.getElementById('username');
    var email = document.getElementById('email');
    var phone = document.getElementById('phone');
    var hasError = false;

    // Username check
    if (!username || username.value.trim() === '') {
        showError('username', 'Username is required.');
        hasError = true;
    } else if (username.value.trim().length < 3) {
        showError('username', 'Username must be at least 3 characters long.');
        hasError = true;
    }

    // Email check
    if (!email || email.value.trim() === '') {
        showError('email', 'Email address is required.');
        hasError = true;
    } else if (!isValidEmail(email.value.trim())) {
        showError('email', 'Please enter a valid email address.');
        hasError = true;
    }

    // Phone check (Malaysian format) - optional field
    if (phone && phone.value.trim() !== '') {
        if (!isValidMalaysianPhone(phone.value.trim())) {
            showError('phone', 'Please enter a valid Malaysian phone number (e.g. 0123456789, 012-3456789, +60123456789).');
            hasError = true;
        }
    }

    return !hasError;
}

/**
 * Validates a Malaysian phone number format.
 * Accepts: 0123456789, 012-3456789, 011-12345678, +60123456789, +60 12-3456789
 * @param {string} phone - The phone number to validate.
 * @returns {boolean} True if the phone matches Malaysian format.
 */
function isValidMalaysianPhone(phone) {
    // Strip all non-digit characters
    var digits = phone.replace(/[^0-9]/g, '');

    // Malaysian mobile: starts with 01x, total 10-11 digits
    // Or with country code: starts with 60, then 1x, total 11-12 digits
    if (/^0[1-9][0-9]{7,9}$/.test(digits)) {
        return true;
    }
    if (/^60[1-9][0-9]{7,9}$/.test(digits)) {
        return true;
    }
    return false;
}

/**
 * Simple email format validation using a regular expression.
 * @param {string} email - The email address to check.
 * @returns {boolean} True if the email looks valid.
 */
function isValidEmail(email) {
    var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

/**
 * Display a validation error message below an input field.
 * @param {string} fieldName - The id attribute of the input field.
 * @param {string} message - The error message to show.
 */
function showError(fieldName, message) {
    var inputField = document.getElementById(fieldName);
    if (!inputField) return;

    // Remove any existing error on this field
    var parent = inputField.parentNode;
    var existing = parent.querySelector('.field-error');
    if (existing) {
        existing.remove();
    }

    // Add a red border to the input
    inputField.classList.add('input-error');

    // Create and insert the error message element
    var errorEl = document.createElement('span');
    errorEl.className = 'field-error';
    errorEl.textContent = message;

    parent.appendChild(errorEl);
}

/**
 * Remove all validation error messages and styling from a form.
 * @param {string} formId - The id attribute of the form element.
 */
function clearErrors(formId) {
    var form = document.getElementById(formId);
    if (!form) return;

    // Remove all error message elements
    var errors = form.querySelectorAll('.field-error');
    errors.forEach(function (error) {
        error.remove();
    });

    // Remove red border from all inputs
    var inputs = form.querySelectorAll('.input-error');
    inputs.forEach(function (input) {
        input.classList.remove('input-error');
    });
}

/**
 * Preview the selected profile photo on profile.php before upload.
 * @param {HTMLInputElement} input - The profile photo file input.
 */
function previewProfilePhoto(input) {
    var preview = document.getElementById('profilePhotoPreview');
    var initial = document.getElementById('profilePhotoInitial');

    if (!preview || !input.files || !input.files[0]) {
        return;
    }

    var reader = new FileReader();
    reader.onload = function (event) {
        preview.src = event.target.result;
        preview.style.display = 'block';
        if (initial) {
            initial.style.display = 'none';
        }
    };
    reader.readAsDataURL(input.files[0]);
}

// --- Profile Save Confirmation Modal ---

/**
 * Open the profile save confirmation modal.
 */
function openProfileSaveModal() {
    var modal = document.getElementById('profileSaveModal');
    if (modal) {
        modal.classList.add('active');
    }
}

/**
 * Close the profile save confirmation modal.
 */
function closeProfileSaveModal() {
    var modal = document.getElementById('profileSaveModal');
    if (modal) {
        modal.classList.remove('active');
    }
}

/**
 * Confirm profile save - submit the form.
 */
function confirmProfileSave() {
    var form = document.getElementById('profileForm');
    if (form) {
        form.submit();
    }
}
