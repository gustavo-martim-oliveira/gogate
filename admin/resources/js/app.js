//

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';
import toastr from 'toastr';
import 'toastr/build/toastr.css';

toastr.options = {
    closeButton: true,
    progressBar: true,
    positionClass: 'toast-top-right',
    timeOut: 5000,
    extendedTimeOut: 2000,
    preventDuplicates: true,
};

window.toastr = toastr;

const showPendingToasts = () => {
    document.querySelectorAll('[data-gogate-toast]').forEach((element) => {
        const type = element.dataset.gogateToast;
        const message = element.textContent?.trim();
        if (message) {
            toastr[type === 'error' ? 'error' : type === 'warning' ? 'warning' : type === 'info' ? 'info' : 'success'](message);
        }
        element.removeAttribute('data-gogate-toast');
    });
};

document.addEventListener('DOMContentLoaded', showPendingToasts);

document.addEventListener('livewire:init', () => {
    Livewire.hook('message.processed', showPendingToasts);
});
