/**
 * Shared helpers used by every module script. Loaded before the module scripts in js_links.blade.php.
 */

/**
 * SweetAlert confirmation
 */
function confirmAction(message, callback) {
    Swal.fire({
        text: message,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Yes'
    }).then((result) => {
        if (result.isConfirmed) callback();
    });
}

/**
 * SweetAlert success helper
 */
function showSuccess(message) {
    Swal.fire({
        icon: 'success',
        text: message,
        timer: 1500,
        showConfirmButton: false
    });
}

/**
 * SweetAlert error helper
 */
function showError(message) {
    Swal.fire({
        icon: 'error',
        text: message,
        timer: 2000,
        showConfirmButton: false
    });
}

/**
 * SweetAlert warning helper (stays open until closed, e.g. "Saved, but the email could not be sent.")
 */
function showWarning(message) {
    Swal.fire({
        icon: 'warning',
        text: message
    });
}

/**
 * SweetAlert for Laravel validator messages ({ field: [messages] })
 */
function showValidationErrors(errors) {
    const messages = Object.values(errors).flat().map(function (message) {
        return $('<div>').text(message).html();
    });

    Swal.fire({
        icon: 'error',
        title: 'Please check the form',
        html: messages.join('<br>')
    });
}
