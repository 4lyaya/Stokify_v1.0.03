document.addEventListener('DOMContentLoaded', function () {
    const registerForm = document.getElementById('registerForm');

    if (registerForm) {
        registerForm.addEventListener('submit', function (e) {
            const password = document.getElementById('password');
            const passwordConfirmation = document.getElementById('password_confirmation');

            if (password.value !== passwordConfirmation.value) {
                e.preventDefault();
                alert('Password dan konfirmasi password tidak sama!');
            }
        });
    }
});