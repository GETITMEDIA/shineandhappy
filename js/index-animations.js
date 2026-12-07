/**
 * ============================================================================
 * INDEX PAGE SCROLL CHOREOGRAPHY (GSAP + ScrollTrigger)
 * Adds section-to-section entrances, staggered reveals, and subtle parallax
 * exclusively on the Index page without altering layout, styles, or content.
 * ============================================================================
 */
(function () {
  function initIndexScrollChoreography() {
    if (typeof window.gsap === 'undefined' || typeof window.ScrollTrigger === 'undefined') return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const gsap = window.gsap;
    const ScrollTrigger = window.ScrollTrigger;
    gsap.registerPlugin(ScrollTrigger);

    const animateOnce = (targets, fromVars, toVars, triggerEl, start = 'top 84%') => {
      const els = Array.from(
        typeof targets === 'string' ? document.querySelectorAll(targets) : targets
      ).filter(Boolean);
      if (!els.length) return;

      gsap.fromTo(els, fromVars, {
        ...toVars,
        clearProps: 'transform,opacity',
        scrollTrigger: {
          trigger: triggerEl || els[0],
          start,
          once: true
        }
      });
    };

    // 1. Subtle section-level transition glide for sections below Best Sellers
    document
      .querySelectorAll(
        'main > section:not(#hero):not(#best-sellers):not(#skin-insights-section):not(#cxSection):not(#wySection):not(#catalog-section)'
      )
      .forEach((section) => {
        gsap.fromTo(
          section,
          { opacity: 0.92 },
          {
            opacity: 1,
            duration: 0.6,
            ease: 'power2.out',
            clearProps: 'opacity',
            scrollTrigger: {
              trigger: section,
              start: 'top 92%',
              once: true
            }
          }
        );
      });

    // 2. Section headers smooth slide-up (skip any already marked [data-nx-reveal])
    [
      '#exclusive-offers .nx-offers__content > *',
      '#shipping-tracking-section .sh-section__head',
      '#newsletter-experience .nx-newsletter__box'
    ].forEach((sel) => {
      animateOnce(
        sel,
        { y: 26, opacity: 0 },
        { y: 0, opacity: 1, duration: 0.72, stagger: 0.08, ease: 'power3.out' },
        document.querySelector(sel)?.closest('section')
      );
    });

    // 3. #creative-categories: soft image scale-in reveal
    animateOnce(
      '#creative-categories .nx-portal__img',
      { scale: 1.07 },
      { scale: 1, duration: 0.95, stagger: 0.08, ease: 'power2.out' },
      document.getElementById('creative-categories'),
      'top 80%'
    );

    // 4. #about-section: visual slide-in, pullquote & metric stagger + floating card parallax
    const aboutSec = document.getElementById('about-section');
    if (aboutSec) {
      animateOnce(
        '#about-section .nx-editorial__main-frame',
        { x: -28, opacity: 0 },
        { x: 0, opacity: 1, duration: 0.85, ease: 'power3.out' },
        aboutSec
      );
      animateOnce(
        '#about-section .nx-editorial__pullquote, #about-section .nx-editorial__metric, #about-section .nx-editorial__actions',
        { y: 24, opacity: 0 },
        { y: 0, opacity: 1, duration: 0.72, stagger: 0.08, ease: 'power3.out' },
        aboutSec
      );
      const floatCard = aboutSec.querySelector('.nx-editorial__floating-card');
      if (floatCard) {
        gsap.fromTo(
          floatCard,
          { y: 18 },
          {
            y: -18,
            ease: 'none',
            scrollTrigger: {
              trigger: aboutSec,
              start: 'top bottom',
              end: 'bottom top',
              scrub: true
            }
          }
        );
      }
    }

    // 5. #showcase-3d: directional callouts & centerpiece entrance
    const sec3d = document.getElementById('showcase-3d');
    if (sec3d) {
      animateOnce(
        '#showcase-3d .nx-3d-switch-btn',
        { y: 16, opacity: 0 },
        { y: 0, opacity: 1, duration: 0.55, stagger: 0.06, ease: 'power2.out' },
        sec3d
      );
      animateOnce(
        '#showcase-3d .nx-3d-callouts--left .nx-3d-node',
        { x: -28, opacity: 0 },
        { x: 0, opacity: 1, duration: 0.75, stagger: 0.12, ease: 'power3.out' },
        sec3d
      );
      animateOnce(
        '#showcase-3d .nx-3d-callouts--right .nx-3d-node',
        { x: 28, opacity: 0 },
        { x: 0, opacity: 1, duration: 0.75, stagger: 0.12, ease: 'power3.out' },
        sec3d
      );
      animateOnce(
        '#showcase-3d .nx-3d-centerpiece',
        { scale: 0.94, opacity: 0 },
        { scale: 1, opacity: 1, duration: 0.85, ease: 'power3.out' },
        sec3d
      );
    }

    // 6. #skincare-experience: subtle image reveal inside lookbook cards
    animateOnce(
      '#skincare-experience .nx-look-card__img',
      { scale: 1.06 },
      { scale: 1, duration: 0.9, stagger: 0.1, ease: 'power2.out' },
      document.getElementById('skincare-experience'),
      'top 80%'
    );

    // 7. #haircare-experience: left stage slide-in
    const hairSec = document.getElementById('haircare-experience');
    if (hairSec) {
      animateOnce(
        '#haircare-experience .nx-haircare__stage',
        { x: -24, opacity: 0 },
        { x: 0, opacity: 1, duration: 0.8, ease: 'power3.out' },
        hairSec
      );
    }

    // 8. #exclusive-offers: collector box scale-fade entrance
    const offersSec = document.getElementById('exclusive-offers');
    if (offersSec) {
      animateOnce(
        '#exclusive-offers .nx-offers__box',
        { y: 28, scale: 0.97, opacity: 0 },
        { y: 0, scale: 1, opacity: 1, duration: 0.82, ease: 'power3.out' },
        offersSec
      );
    }

    // 9. #customer-love: staggered review cards entrance
    const reviewsSec = document.getElementById('customer-love');
    if (reviewsSec) {
      animateOnce(
        '#customer-love .nx-review-card',
        { y: 26, opacity: 0 },
        { y: 0, opacity: 1, duration: 0.7, stagger: 0.08, ease: 'power3.out' },
        reviewsSec,
        'top 82%'
      );
    }

    // 10. #shipping-tracking-section: rate table rows stagger
    const shipSec = document.getElementById('shipping-tracking-section');
    if (shipSec) {
      animateOnce(
        '#shipping-tracking-section .sh-rate-table tbody tr',
        { y: 14, opacity: 0 },
        { y: 0, opacity: 1, duration: 0.55, stagger: 0.06, ease: 'power2.out' },
        shipSec,
        'top 78%'
      );
    }

    ScrollTrigger.refresh();
  }

  window.addEventListener('load', initIndexScrollChoreography);
})();
