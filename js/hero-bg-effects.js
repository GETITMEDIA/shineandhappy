/**
 * ============================================================================
 * HERO BACKGROUND AMBIENT EFFECTS CONTROLLER
 * Populates lightweight floating particles & subtle pointer parallax inside
 * #shHeroBgFx without altering hero layout, text, pedestal, or interactions.
 * ============================================================================
 */
(function () {
  function initHeroBgEffects() {
    const host = document.getElementById('shHeroBgFx');
    const hero = document.getElementById('hero');
    if (!host || !hero) return;

    const particleLayer = document.createElement('div');
    particleLayer.className = 'sh-hero-particles';

    const motes = [
      { left: '6%', top: '22%', size: 8, dur: '10s', delay: '-1s', dx: '14px', dy: '-24px', op: 0.52 },
      { left: '14%', top: '68%', size: 11, dur: '13s', delay: '-4s', dx: '18px', dy: '-28px', op: 0.45 },
      { left: '24%', top: '16%', size: 6, dur: '9.5s', delay: '-2s', dx: '-12px', dy: '-22px', op: 0.65, spark: true },
      { left: '34%', top: '78%', size: 9, dur: '12s', delay: '-5s', dx: '16px', dy: '-26px', op: 0.48 },
      { left: '42%', top: '28%', size: 7, dur: '11s', delay: '-3s', dx: '12px', dy: '-20px', op: 0.56 },
      { left: '48%', top: '62%', size: 12, dur: '14s', delay: '-6s', dx: '-16px', dy: '-30px', op: 0.42 },
      { left: '54%', top: '18%', size: 7, dur: '10.5s', delay: '-1.5s', dx: '10px', dy: '-22px', op: 0.6, spark: true },
      { left: '62%', top: '76%', size: 10, dur: '12.5s', delay: '-4.5s', dx: '-14px', dy: '-25px', op: 0.5 },
      { left: '72%', top: '14%', size: 8, dur: '9.8s', delay: '-2.8s', dx: '14px', dy: '-18px', op: 0.62 },
      { left: '82%', top: '34%', size: 6, dur: '11.5s', delay: '-5.5s', dx: '-12px', dy: '-24px', op: 0.65, spark: true },
      { left: '89%', top: '68%', size: 11, dur: '13.5s', delay: '-3.2s', dx: '-18px', dy: '-26px', op: 0.46 },
      { left: '94%', top: '22%', size: 9, dur: '10.8s', delay: '-6.2s', dx: '-10px', dy: '-20px', op: 0.54 },
      { left: '28%', top: '48%', size: 5, dur: '9.2s', delay: '-1.8s', dx: '12px', dy: '-18px', op: 0.62, spark: true },
      { left: '67%', top: '42%', size: 6, dur: '10.2s', delay: '-3.8s', dx: '-14px', dy: '-22px', op: 0.58 }
    ];

    motes.forEach((m) => {
      const dot = document.createElement('span');
      dot.className = 'sh-hero-mote' + (m.spark ? ' sh-hero-mote--spark' : '');
      dot.style.left = m.left;
      dot.style.top = m.top;
      dot.style.width = `${m.size}px`;
      dot.style.height = `${m.size}px`;
      dot.style.setProperty('--mote-dur', m.dur);
      dot.style.setProperty('--mote-delay', m.delay);
      dot.style.setProperty('--mote-dx', m.dx);
      dot.style.setProperty('--mote-dy', m.dy);
      dot.style.setProperty('--mote-op', String(m.op));
      particleLayer.appendChild(dot);
    });

    host.innerHTML = `
      <span class="sh-hero-orb sh-hero-orb--rose"></span>
      <span class="sh-hero-orb sh-hero-orb--peach"></span>
      <span class="sh-hero-orb sh-hero-orb--gold"></span>
      <span class="sh-hero-ring sh-hero-ring--outer"></span>
      <span class="sh-hero-ring sh-hero-ring--inner"></span>
    `;
    host.appendChild(particleLayer);

    // Subtle pointer parallax on desktop (GPU transform only)
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!reduceMotion && window.innerWidth > 900) {
      let rafId = null;
      hero.addEventListener('pointermove', (e) => {
        if (rafId) return;
        rafId = window.requestAnimationFrame(() => {
          const rect = hero.getBoundingClientRect();
          const nx = (e.clientX - rect.left) / rect.width - 0.5;
          const ny = (e.clientY - rect.top) / rect.height - 0.5;
          particleLayer.style.transform = `translate3d(${(-nx * 14).toFixed(1)}px, ${(-ny * 10).toFixed(1)}px, 0)`;
          rafId = null;
        });
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initHeroBgEffects);
  } else {
    initHeroBgEffects();
  }
})();
