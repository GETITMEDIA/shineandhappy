/* ==========================================================================
   SHINE & HAPPY — GLOBAL REUSABLE MOUSE CURSOR & AMBIENT AURA
   Exact visual & motion behavior from about.html applied site-wide.
   - Zero interference with clicks, forms, dropdowns, or dynamic DOM content.
   - Automatically disabled on touch devices & prefers-reduced-motion.
   ========================================================================== */
(function () {
  'use strict';

  if (window.__SH_GLOBAL_CURSOR_INIT__) return;

  const prefersReduced =
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const isFinePointer =
    window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

  if (prefersReduced || !isFinePointer) return;

  window.__SH_GLOBAL_CURSOR_INIT__ = true;

  function initGlobalCursor() {
    if (!document.body) return;

    // 1. Inject exact shared styles once (works even on standalone pages)
    if (!document.getElementById('shGlobalCursorStyle')) {
      const style = document.createElement('style');
      style.id = 'shGlobalCursorStyle';
      style.textContent = `
        .ab-cursor-glow,
        .ab-cursor-ring,
        .ab-cursor-ripple {
          position: fixed;
          top: 0;
          left: 0;
          pointer-events: none !important;
          border-radius: 50%;
          user-select: none;
          -webkit-user-select: none;
        }
        .ab-cursor-glow {
          width: 340px;
          height: 340px;
          margin: -170px 0 0 -170px;
          background: radial-gradient(circle, rgba(217, 93, 43, 0.12) 0%, rgba(201, 161, 85, 0.06) 45%, transparent 72%);
          z-index: 99980;
          opacity: 0;
          transition: opacity 0.35s ease;
          will-change: transform;
        }
        .ab-cursor-ring {
          width: 32px;
          height: 32px;
          margin: -16px 0 0 -16px;
          border: 1.5px solid rgba(20, 56, 41, 0.45);
          background: transparent;
          z-index: 99990;
          opacity: 0;
          transition: opacity 0.3s ease, width 0.25s ease, height 0.25s ease, margin 0.25s ease, border-color 0.25s ease, background-color 0.25s ease;
          will-change: transform;
        }
        .ab-cursor-ring.is-hover {
          width: 58px;
          height: 58px;
          margin: -29px 0 0 -29px;
          border-color: rgba(217, 93, 43, 0.85);
          background: rgba(217, 93, 43, 0.08);
        }
        .ab-cursor-ring.is-pressed {
          width: 24px;
          height: 24px;
          margin: -12px 0 0 -12px;
          border-color: rgba(217, 93, 43, 0.95);
          background: rgba(217, 93, 43, 0.16);
        }
        .ab-cursor-ring.is-hover.is-pressed {
          width: 46px;
          height: 46px;
          margin: -23px 0 0 -23px;
        }
        .ab-cursor-ripple {
          width: 18px;
          height: 18px;
          margin: -9px 0 0 -9px;
          border: 1.5px solid rgba(217, 93, 43, 0.65);
          z-index: 99985;
          animation: shCursorRipple 0.52s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        @keyframes shCursorRipple {
          0% {
            opacity: 0.85;
            transform: translate3d(var(--rx), var(--ry), 0) scale(0.8);
          }
          100% {
            opacity: 0;
            transform: translate3d(var(--rx), var(--ry), 0) scale(3.4);
          }
        }
        @media (hover: none), (pointer: coarse), (prefers-reduced-motion: reduce) {
          .ab-cursor-glow,
          .ab-cursor-ring,
          .ab-cursor-ripple {
            display: none !important;
          }
        }
      `;
      document.head.appendChild(style);
    }

    // 2. Reuse existing DOM elements (e.g. on about.html) or create once
    let glow = document.getElementById('abCursorGlow');
    if (!glow) {
      glow = document.createElement('div');
      glow.id = 'abCursorGlow';
      glow.className = 'ab-cursor-glow';
      glow.setAttribute('aria-hidden', 'true');
      document.body.appendChild(glow);
    }

    let ring = document.getElementById('abCursorRing');
    if (!ring) {
      ring = document.createElement('div');
      ring.id = 'abCursorRing';
      ring.className = 'ab-cursor-ring';
      ring.setAttribute('aria-hidden', 'true');
      document.body.appendChild(ring);
    }

    // 3. Smooth lerp tracking matching about.html (glow: 0.10, ring: 0.22)
    let tx = -300;
    let ty = -300;
    let gx = -300;
    let gy = -300;
    let rx = -300;
    let ry = -300;
    let visible = false;

    const INTERACTIVE_SELECTOR = [
      'a',
      'button',
      'input',
      'select',
      'textarea',
      'label',
      'summary',
      '[role="button"]',
      '[data-sh-open-cart]',
      '[data-sh-open-search]',
      '[data-sh-open-tracking]',
      '.ab-cat-tile',
      '.ab-bot-btn',
      '.ab-contact-card',
      '.sh-card',
      '.product-card',
      '.sh-ref-card',
      '.sh-subcat-card',
      '.sh-search-chip',
      '.nx-social-pill',
      'img[onclick]',
    ].join(', ');

    window.addEventListener(
      'mousemove',
      (e) => {
        tx = e.clientX;
        ty = e.clientY;
        if (!visible) {
          visible = true;
          gx = tx;
          gy = ty;
          rx = tx;
          ry = ty;
          glow.style.opacity = '1';
          ring.style.opacity = '1';
        }
        const target = e.target;
        const isInteractive = !!(target && target.closest && target.closest(INTERACTIVE_SELECTOR));
        ring.classList.toggle('is-hover', isInteractive);
      },
      { passive: true }
    );

    document.addEventListener('mouseleave', () => {
      visible = false;
      glow.style.opacity = '0';
      ring.style.opacity = '0';
      ring.classList.remove('is-hover', 'is-pressed');
    });

    window.addEventListener(
      'mousedown',
      (e) => {
        if (e.button !== 0) return;
        ring.classList.add('is-pressed');
        const ripple = document.createElement('span');
        ripple.className = 'ab-cursor-ripple';
        ripple.setAttribute('aria-hidden', 'true');
        ripple.style.setProperty('--rx', `${e.clientX}px`);
        ripple.style.setProperty('--ry', `${e.clientY}px`);
        document.body.appendChild(ripple);
        ripple.addEventListener('animationend', () => ripple.remove(), { once: true });
      },
      { passive: true }
    );

    window.addEventListener(
      'mouseup',
      () => {
        ring.classList.remove('is-pressed');
      },
      { passive: true }
    );

    // Only animate while the cursor is catching up; sleep when it has settled (saves CPU while scrolling)
    let running = false;
    function animateCursor() {
      if (visible) {
        gx += (tx - gx) * 0.1;
        gy += (ty - gy) * 0.1;
        rx += (tx - rx) * 0.22;
        ry += (ty - ry) * 0.22;
        glow.style.transform = `translate3d(${gx.toFixed(1)}px, ${gy.toFixed(1)}px, 0)`;
        ring.style.transform = `translate3d(${rx.toFixed(1)}px, ${ry.toFixed(1)}px, 0)`;
      }
      if (visible && (Math.abs(tx - gx) > 0.3 || Math.abs(ty - gy) > 0.3 || Math.abs(tx - rx) > 0.3 || Math.abs(ty - ry) > 0.3)) {
        window.requestAnimationFrame(animateCursor);
      } else {
        running = false;
      }
    }
    function wakeCursor() {
      if (!running) { running = true; window.requestAnimationFrame(animateCursor); }
    }
    window.addEventListener('mousemove', wakeCursor, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initGlobalCursor, { once: true });
  } else {
    initGlobalCursor();
  }
})();
