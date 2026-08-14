document.addEventListener('DOMContentLoaded', function () {

    function showToast(id, message) {
        const toastElement = document.getElementById(id);

        if (!toastElement) {
            return;
        }

        const messageElement = toastElement.querySelector('span');

        if (messageElement) {
            messageElement.textContent = message;
        }

        const toast = bootstrap.Toast.getOrCreateInstance(toastElement);
        toast.show();
    }

    window.AppToast = {

        success(message) {
            showToast('toast-app-success', message);
        },

        error(message) {
            showToast('toast-app-error', message);
        },

        warning(message) {
            showToast('toast-app-warning', message);
        },

        info(message) {
            showToast('toast-app-info', message);
        }
    };
});