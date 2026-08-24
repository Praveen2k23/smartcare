document.addEventListener('DOMContentLoaded', () => {
    const wrapper  = document.getElementById('cardWrapper');
    const toSignup = document.getElementById('toSignup');
    const toLogin  = document.getElementById('toLogin');

    // Slide to signup face
    toSignup && toSignup.addEventListener('click', () => {
        wrapper.classList.add('show-signup');
    });

    // Slide back to login face
    toLogin && toLogin.addEventListener('click', () => {
        wrapper.classList.remove('show-signup');
    });
});