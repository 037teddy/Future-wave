<section class="auth-slideshow" aria-label="Featured Future Wave Designs artwork" data-auth-slideshow>
    <div class="auth-slide is-active" aria-hidden="false">
        <img src="../images/pexels-alwinjohnson-32322668.jpg" alt="Future Wave Designs emblem">
        <div class="auth-slide-caption">
            <p>Future Wave Designs</p>
            <h3>Ideas made visible.</h3>
        </div>
    </div>
    <div class="auth-slide" aria-hidden="true">
        <img src="../images/pexels-magda-ehlers-pexels-1339365.jpg" alt="Future Wave Designs logo artwork">
        <div class="auth-slide-caption">
            <p>Made for your next big idea</p>
            <h3>Bring your vision to life.</h3>
        </div>
    </div>
    <div class="auth-slide" aria-hidden="true">
        <img src="../images/pexels-wwarby-19658272.jpg" alt="Future Wave Designs brand mark">
        <div class="auth-slide-caption">
            <p>Creative work, together</p>
            <h3>Let’s make something memorable.</h3>
        </div>
    </div>
    <div class="auth-slide-controls">
        <div class="auth-slide-dots" aria-label="Choose artwork slide">
            <button class="auth-slide-dot" type="button" aria-label="Show slide 1" aria-current="true"></button>
            <button class="auth-slide-dot" type="button" aria-label="Show slide 2" aria-current="false"></button>
            <button class="auth-slide-dot" type="button" aria-label="Show slide 3" aria-current="false"></button>
        </div>
        <div class="auth-slide-arrows">
            <button class="auth-slide-arrow" type="button" data-slide-previous aria-label="Previous slide">&#8592;</button>
            <button class="auth-slide-arrow" type="button" data-slide-next aria-label="Next slide">&#8594;</button>
        </div>
    </div>
</section>
<script>
(() => {
    const slideshow = document.querySelector('[data-auth-slideshow]');
    if (!slideshow) return;

    const slides = Array.from(slideshow.querySelectorAll('.auth-slide'));
    const dots = Array.from(slideshow.querySelectorAll('.auth-slide-dot'));
    let current = 0;
    let timer;

    const showSlide = (index) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, position) => {
            const active = position === current;
            slide.classList.toggle('is-active', active);
            slide.setAttribute('aria-hidden', String(!active));
            dots[position].setAttribute('aria-current', String(active));
        });
    };

    const stopTimer = () => window.clearInterval(timer);
    const startTimer = () => {
        stopTimer();
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            timer = window.setInterval(() => showSlide(current + 1), 5500);
        }
    };

    dots.forEach((dot, index) => dot.addEventListener('click', () => {
        showSlide(index);
        startTimer();
    }));
    slideshow.querySelector('[data-slide-previous]').addEventListener('click', () => {
        showSlide(current - 1);
        startTimer();
    });
    slideshow.querySelector('[data-slide-next]').addEventListener('click', () => {
        showSlide(current + 1);
        startTimer();
    });
    slideshow.addEventListener('mouseenter', stopTimer);
    slideshow.addEventListener('mouseleave', startTimer);
    slideshow.addEventListener('focusin', stopTimer);
    slideshow.addEventListener('focusout', (event) => {
        if (!slideshow.contains(event.relatedTarget)) startTimer();
    });

    startTimer();
})();
</script>
