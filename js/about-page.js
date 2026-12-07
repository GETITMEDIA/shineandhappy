/* ==========================================================================
   SHINE & HAPPY — CREATIVE-AGENCY ABOUT US INTERACTIONS & MOTION ENGINE
   ========================================================================== */
(function () {
  'use strict';

  const prefersReduced =
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const isFinePointer =
    window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  /* 1. SCROLL REVEAL CHOREOGRAPHY */
  const revealEls = document.querySelectorAll('.ab-reveal');
  if (prefersReduced || !('IntersectionObserver' in window)) {
    revealEls.forEach((el) => el.classList.add('is-in'));
  } else {
    const revealObs = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-in');
            revealObs.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.12, rootMargin: '0px 0px -36px 0px' }
    );
    revealEls.forEach((el) => revealObs.observe(el));
  }

  /* 2. READING PROGRESS BAR + CHAPTER RAIL SPY + PARALLAX */
  const progressBar = document.getElementById('abProgressBar');
  const parallaxEls = document.querySelectorAll('[data-ab-parallax]');
  const railDots = Array.from(document.querySelectorAll('#abRail .ab-rail__dot'));
  const chapterSections = railDots
    .map((dot) => document.getElementById(dot.dataset.section))
    .filter(Boolean);

  let rafPending = false;
  function onScrollFrame() {
    rafPending = false;
    const scrollTop = window.scrollY || document.documentElement.scrollTop || 0;
    const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);

    if (progressBar) {
      progressBar.style.width = `${Math.min(100, Math.max(0, (scrollTop / docHeight) * 100)).toFixed(2)}%`;
    }

    // Chapter Rail Active State
    if (chapterSections.length) {
      const marker = scrollTop + window.innerHeight * 0.36;
      let activeId = chapterSections[0].id;
      for (let i = 0; i < chapterSections.length; i++) {
        if (chapterSections[i].offsetTop <= marker) {
          activeId = chapterSections[i].id;
        }
      }
      railDots.forEach((dot) => {
        dot.classList.toggle('is-active', dot.dataset.section === activeId);
      });
    }

    // Subtle Scroll Parallax on Desktop
    if (!prefersReduced && window.innerWidth > 1024) {
      parallaxEls.forEach((el) => {
        const speed = parseFloat(el.getAttribute('data-ab-parallax')) || 0;
        const rect = el.getBoundingClientRect();
        const offset = (rect.top - window.innerHeight * 0.5) * speed;
        el.style.transform = `translate3d(0, ${offset.toFixed(1)}px, 0)`;
      });
    }
  }

  window.addEventListener(
    'scroll',
    () => {
      if (!rafPending) {
        rafPending = true;
        window.requestAnimationFrame(onScrollFrame);
      }
    },
    { passive: true }
  );
  onScrollFrame();

  /* 3. ANIMATED STAT COUNTERS (FROM DOCUMENT DATA) */
  const counterEls = document.querySelectorAll('[data-ab-count]');
  if (counterEls.length && !prefersReduced && 'IntersectionObserver' in window) {
    const countObs = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          const el = entry.target;
          const target = parseInt(el.dataset.abCount, 10) || 0;
          const suffix = el.dataset.abSuffix || '';
          const duration = 900;
          const start = performance.now();
          function tick(now) {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            el.textContent = `${Math.round(target * eased)}${suffix}`;
            if (p < 1) requestAnimationFrame(tick);
          }
          requestAnimationFrame(tick);
          countObs.unobserve(el);
        });
      },
      { threshold: 0.45 }
    );
    counterEls.forEach((el) => countObs.observe(el));
  }

  /* 4. HERO AMBIENT BOTANICAL PARTICLE CANVAS */
  const canvas = document.getElementById('abHeroCanvas');
  if (canvas && !prefersReduced) {
    const ctx = canvas.getContext('2d');
    if (ctx) {
      let w = 0;
      let h = 0;
      const mouse = { x: -9999, y: -9999 };
      const count = window.innerWidth < 768 ? 18 : 34;
      const motes = [];

      function resizeCanvas() {
        const rect = canvas.parentElement.getBoundingClientRect();
        w = canvas.width = Math.max(1, Math.floor(rect.width));
        h = canvas.height = Math.max(1, Math.floor(rect.height));
      }
      resizeCanvas();
      window.addEventListener('resize', resizeCanvas, { passive: true });

      for (let i = 0; i < count; i++) {
        motes.push({
          x: Math.random() * w,
          y: Math.random() * h,
          r: 1.6 + Math.random() * 3.4,
          vx: (Math.random() - 0.5) * 0.35,
          vy: -0.15 - Math.random() * 0.32,
          color: i % 3 === 0 ? 'rgba(217,93,43,0.28)' : i % 3 === 1 ? 'rgba(201,161,85,0.34)' : 'rgba(20,56,41,0.2)',
        });
      }

      canvas.parentElement.addEventListener(
        'mousemove',
        (e) => {
          const rect = canvas.getBoundingClientRect();
          mouse.x = e.clientX - rect.left;
          mouse.y = e.clientY - rect.top;
        },
        { passive: true }
      );

      let heroVisible = true;
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(
          (entries) => {
            heroVisible = entries[0]?.isIntersecting ?? true;
          },
          { threshold: 0.02 }
        ).observe(canvas.parentElement);
      }

      function drawMotes() {
        if (heroVisible) {
          ctx.clearRect(0, 0, w, h);
          for (let i = 0; i < motes.length; i++) {
            const m = motes[i];
            const dx = m.x - mouse.x;
            const dy = m.y - mouse.y;
            const dist = Math.hypot(dx, dy);
            if (dist > 0 && dist < 110) {
              m.x += (dx / dist) * 0.7;
              m.y += (dy / dist) * 0.7;
            }
            m.x += m.vx;
            m.y += m.vy;
            if (m.y < -10) {
              m.y = h + 10;
              m.x = Math.random() * w;
            }
            if (m.x < -10) m.x = w + 10;
            if (m.x > w + 10) m.x = -10;

            ctx.beginPath();
            ctx.arc(m.x, m.y, m.r, 0, Math.PI * 2);
            ctx.fillStyle = m.color;
            ctx.fill();
          }
        }
        requestAnimationFrame(drawMotes);
      }
      requestAnimationFrame(drawMotes);
    }
  }

  /* 5. HERO 3D STAGE TILT + CURSOR AURA + MAGNETIC BUTTONS (DESKTOP FINE POINTER) */
  if (isFinePointer && !prefersReduced) {
    const heroStage = document.getElementById('abHeroStage');
    const heroTilt = document.getElementById('abHeroTilt');
    if (heroStage && heroTilt) {
      heroStage.addEventListener('mousemove', (e) => {
        const rect = heroStage.getBoundingClientRect();
        const nx = (e.clientX - rect.left) / rect.width - 0.5;
        const ny = (e.clientY - rect.top) / rect.height - 0.5;
        heroTilt.style.transform = `rotateY(${(nx * 10).toFixed(2)}deg) rotateX(${(-ny * 10).toFixed(2)}deg)`;
      });
      heroStage.addEventListener('mouseleave', () => {
        heroTilt.style.transform = 'rotateY(0deg) rotateX(0deg)';
      });
    }

    // Cursor Glow + Ring is handled globally by js/global-cursor.js

    // Magnetic Buttons
    document.querySelectorAll('[data-ab-magnetic]').forEach((btn) => {
      btn.addEventListener('mousemove', (e) => {
        const rect = btn.getBoundingClientRect();
        const x = (e.clientX - rect.left - rect.width / 2) * 0.22;
        const y = (e.clientY - rect.top - rect.height / 2) * 0.22;
        btn.style.transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
      });
      btn.addEventListener('mouseleave', () => {
        btn.style.transform = 'translate3d(0, 0, 0)';
      });
    });

    // Spotlight Contact Cards
    document.querySelectorAll('[data-ab-spotlight]').forEach((card) => {
      card.addEventListener('mousemove', (e) => {
        const rect = card.getBoundingClientRect();
        card.style.setProperty('--mx', `${(((e.clientX - rect.left) / rect.width) * 100).toFixed(1)}%`);
        card.style.setProperty('--my', `${(((e.clientY - rect.top) / rect.height) * 100).toFixed(1)}%`);
      });
    });
  }

  /* 6. DRAGGABLE HORIZONTAL PRODUCT RANGE RAIL + ARROWS */
  const hRail = document.getElementById('abHorizontalRail');
  const prevBtn = document.getElementById('abRailPrev');
  const nextBtn = document.getElementById('abRailNext');
  if (hRail) {
    if (prevBtn) {
      prevBtn.addEventListener('click', () => {
        hRail.scrollBy({ left: -320, behavior: 'smooth' });
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        hRail.scrollBy({ left: 320, behavior: 'smooth' });
      });
    }

    let isDown = false;
    let startX = 0;
    let scrollLeft = 0;
    hRail.addEventListener('mousedown', (e) => {
      isDown = true;
      hRail.classList.add('is-dragging');
      startX = e.pageX - hRail.offsetLeft;
      scrollLeft = hRail.scrollLeft;
    });
    window.addEventListener('mouseup', () => {
      isDown = false;
      hRail.classList.remove('is-dragging');
    });
    hRail.addEventListener('mousemove', (e) => {
      if (!isDown) return;
      e.preventDefault();
      const x = e.pageX - hRail.offsetLeft;
      hRail.scrollLeft = scrollLeft - (x - startX) * 1.4;
    });
  }

  /* 7. INTERACTIVE SIGNATURE BOTANICALS SPOTLIGHT STAGE */
  const botButtons = document.querySelectorAll('.ab-bot-btn');
  const botImg = document.getElementById('abBotImg');
  const botTag = document.getElementById('abBotTag');
  const botTitle = document.getElementById('abBotTitle');
  const botLink = document.getElementById('abBotLink');

  if (botButtons.length && botImg && botTitle) {
    let swapTimer = null;
    function activateBotanical(btn) {
      if (btn.classList.contains('is-active')) return;
      botButtons.forEach((b) => b.classList.remove('is-active'));
      btn.classList.add('is-active');

      const name = btn.dataset.botName || '';
      const tag = btn.dataset.botTag || '';
      const imgSrc = btn.dataset.botImg || '';
      const href = btn.dataset.botLink || 'category/face-care.html';

      botImg.classList.add('is-swapping');
      clearTimeout(swapTimer);
      swapTimer = setTimeout(() => {
        botImg.src = imgSrc;
        botImg.alt = `${name} product showcase`;
        if (botTag) botTag.textContent = tag;
        botTitle.textContent = name;
        if (botLink) botLink.setAttribute('href', href);
        botImg.classList.remove('is-swapping');
      }, 150);
    }

    botButtons.forEach((btn) => {
      btn.addEventListener('click', () => activateBotanical(btn));
      if (isFinePointer) {
        btn.addEventListener('mouseenter', () => activateBotanical(btn));
      }
    });
  }

  /* 8. GSAP + SCROLLTRIGGER CINEMATIC MOTION (PROGRESSIVE ENHANCEMENT) */
  if (!prefersReduced && typeof window.gsap !== 'undefined' && typeof window.ScrollTrigger !== 'undefined') {
    window.gsap.registerPlugin(window.ScrollTrigger);

    window.gsap.utils.toArray('.ab-story-card__media img').forEach((img) => {
      window.gsap.fromTo(
        img,
        { scale: 1.14, yPercent: -4 },
        {
          scale: 1.02,
          yPercent: 4,
          ease: 'none',
          scrollTrigger: {
            trigger: img.closest('.ab-story-card'),
            start: 'top bottom',
            end: 'bottom top',
            scrub: true,
          },
        }
      );
    });
  }
})();
