/** SweetAlert2 (Herozi) confirmation that resolves to true/false. */
export default function confirmAction(title, text = '', confirmButtonText = 'Yes, continue', icon = 'warning') {
    if (!window.Swal) return Promise.resolve(window.confirm(`${title}\n\n${text}`));

    return window.Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText: 'Cancel',
        customClass: { confirmButton: `btn ${icon === 'warning' ? 'btn-danger' : 'btn-primary'} me-2`, cancelButton: 'btn btn-light' },
        buttonsStyling: false,
    }).then((result) => result.isConfirmed);
}
