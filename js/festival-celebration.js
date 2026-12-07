/**
 * ============================================================================
 * FESTIVAL CELEBRATION INTRO ANIMATION & ANIMATED PROMOTIONAL POPUP ENGINE
 * Shine & Happy (Greenlake Naturals) — Production-Grade Celebration Engine
 * ============================================================================
 */

(function (window, document) {
  'use strict';

  const STORAGE_KEY_SESSION = 'gw_fest_celebration_seen_session';
  const STORAGE_KEY_DAILY = 'gw_fest_celebration_seen_day';

  const FestivalCelebration = {
    config: null,
    activeRoot: null,
    canvas: null,
    ctx: null,
    animId: null,
    particles: [],
    rockets: [],
    confetti: [],
    snowflakes: [],
    isRunning: false,
    startTime: 0,

    init: async function () {
      // Avoid initializing on admin pages automatically
      if (window.location.pathname.includes('/admin-main/') || window.location.pathname.includes('/admin-courier/')) {
        return;
      }

      try {
        const campaign = await this.fetchCampaign();
        if (!campaign || !campaign.campaignEnabled) {
          return;
        }

        // Frequency Check
        if (!this.checkDisplayFrequency(campaign.displayFrequency)) {
          return;
        }

        this.config = campaign;

        // Wait until document is ready
        if (document.readyState === 'complete') {
          this.startCelebration();
        } else {
          window.addEventListener('load', () => this.startCelebration(), { once: true });
        }
      } catch (err) {
        console.warn('Festival Celebration notice:', err);
      }
    },

    fetchCampaign: async function () {
      const basePrefix = document.body?.getAttribute('data-base-prefix') || '';
      const endpoints = [
        `${basePrefix}api/festival-campaign.php`,
        `${basePrefix}data/festival_campaign.json`
      ];

      for (const url of endpoints) {
        try {
          const res = await fetch(url, { cache: 'no-store' });
          if (res.ok) {
            const data = await res.json();
            const campaign = data.campaign || data;
            if (campaign) return campaign;
          }
        } catch (e) {
          // try fallback
        }
      }
      return null;
    },

    checkDisplayFrequency: function (frequency) {
      if (frequency === 'always') return true;

      if (frequency === 'once_per_session') {
        if (sessionStorage.getItem(STORAGE_KEY_SESSION)) return false;
      } else if (frequency === 'once_per_day') {
        const lastSeen = localStorage.getItem(STORAGE_KEY_DAILY);
        if (lastSeen) {
          const hoursAgo = (Date.now() - parseInt(lastSeen, 10)) / (1000 * 60 * 60);
          if (hoursAgo < 24) return false;
        }
      }
      return true;
    },

    markAsSeen: function () {
      if (!this.config) return;
      const freq = this.config.displayFrequency;
      if (freq === 'once_per_session') {
        sessionStorage.setItem(STORAGE_KEY_SESSION, '1');
      } else if (freq === 'once_per_day') {
        localStorage.setItem(STORAGE_KEY_DAILY, String(Date.now()));
      }
    },

    startCelebration: function () {
      if (!this.config) return;

      const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      const isIntro = this.config.introAnimationEnabled && !prefersReducedMotion;
      const isPopup = this.config.promotionalPopupEnabled;

      if (!isIntro && !isPopup) {
        return;
      }

      this.buildDOM(document.body, isIntro, isPopup);

      if (isIntro) {
        this.startParticleEngine();
      }

      if (isPopup) {
        const delayMs = isIntro ? (this.config.popupDelay || 2) * 1000 : 300;
        setTimeout(() => {
          this.revealPopup();
        }, delayMs);
      }
    },

    buildDOM: function (container, isIntro, isPopup) {
      this.destroy();

      const theme = this.config.theme || 'diwali';
      const root = document.createElement('div');
      root.id = 'gwFestivalCelebration';
      root.className = 'gw-fest-root';

      // 1. Ambient Backdrop
      const backdrop = document.createElement('div');
      backdrop.className = 'gw-fest-backdrop';
      root.appendChild(backdrop);

      // 2. Fireworks/Particle Canvas
      if (isIntro && this.config.fireworksEnabled) {
        const canvas = document.createElement('canvas');
        canvas.className = 'gw-fest-canvas';
        root.appendChild(canvas);
        this.canvas = canvas;
        this.ctx = canvas.getContext('2d');
        this.resizeCanvas();
      }

      // 3. Theme-Specific Visual Decorations
      if (this.config.decorationsEnabled) {
        const decos = document.createElement('div');
        decos.className = 'gw-fest-decorations';

        if (theme === 'diwali') {
          decos.innerHTML = `
            <div class="gw-fest-diya gw-fest-diya--left" aria-hidden="true">
              <div class="gw-fest-diya-flame"></div>
              <svg viewBox="0 0 60 40" fill="none"><path d="M5 25C15 38 45 38 55 25C50 32 35 36 30 36C25 36 10 32 5 25Z" fill="#b45309"/><path d="M8 24C18 32 42 32 52 24C44 28 34 30 30 30C26 30 16 28 8 24Z" fill="#f59e0b"/></svg>
            </div>
            <div class="gw-fest-diya gw-fest-diya--right" aria-hidden="true">
              <div class="gw-fest-diya-flame"></div>
              <svg viewBox="0 0 60 40" fill="none"><path d="M5 25C15 38 45 38 55 25C50 32 35 36 30 36C25 36 10 32 5 25Z" fill="#b45309"/><path d="M8 24C18 32 42 32 52 24C44 28 34 30 30 30C26 30 16 28 8 24Z" fill="#f59e0b"/></svg>
            </div>
          `;
        } else if (theme === 'christmas') {
          let bulbsHtml = '';
          for (let i = 0; i < 24; i++) {
            bulbsHtml += `<div class="gw-fest-light-bulb" style="animation-delay:${(i * 0.15) % 1.2}s"></div>`;
          }
          decos.innerHTML = `<div class="gw-fest-fairy-lights" aria-hidden="true">${bulbsHtml}</div>`;
        } else if (theme === 'pongal') {
          decos.innerHTML = `
            <div class="gw-fest-pongal-pot" aria-hidden="true">
              <svg viewBox="0 0 80 80" fill="none">
                <ellipse cx="40" cy="55" rx="30" ry="22" fill="#d97706"/>
                <path d="M25 35C25 35 30 42 40 42C50 42 55 35 55 35L48 24H32L25 35Z" fill="#b45309"/>
                <path d="M24 24C24 16 56 16 56 24C56 27 24 27 24 24Z" fill="#fef08a"/>
                <circle cx="34" cy="18" r="6" fill="#ffffff" opacity="0.9"/>
                <circle cx="44" cy="16" r="7" fill="#ffffff" opacity="0.95"/>
                <circle cx="40" cy="12" r="5" fill="#ffffff"/>
              </svg>
            </div>
          `;
        }
        root.appendChild(decos);
      }

      // 4. Center Promotional Popup Modal
      if (isPopup) {
        const modalWrap = document.createElement('div');
        modalWrap.className = 'gw-fest-modal-wrapper';

        const basePrefix = document.body?.getAttribute('data-base-prefix') || (this.config.basePrefix || '');
        const imageSrc = this.resolveAssetUrl(this.config.popupImage, basePrefix);
        const destinationUrl = this.resolveLink(this.config.destinationLink, basePrefix);

        // Product preview markup (if available)
        let productCardHtml = '';
        if (this.config.productPreview) {
          const p = Object.assign({}, this.config.productPreview);
          const liveProd = window.gloworaStore && p.id ? window.gloworaStore.findProduct(p.id) : null;
          if (liveProd) {
            const lp = window.gloworaStore.calculatePricing(liveProd);
            p.salePrice = lp.effectivePrice;
            p.regularPrice = lp.originalPrice || lp.effectivePrice;
          }
          const pImg = this.resolveAssetUrl(p.image, basePrefix);
          productCardHtml = `
            <div class="gw-fest-product-card">
              <img src="${pImg}" alt="${p.name}" />
              <div class="gw-fest-product-info">
                <div class="gw-fest-product-name">${p.name}</div>
                <div class="gw-fest-product-price">
                  ₹${Number(p.salePrice).toFixed(2)}
                  ${p.regularPrice > p.salePrice ? `<del>₹${Number(p.regularPrice).toFixed(2)}</del>` : ''}
                </div>
              </div>
            </div>
          `;
        }

        let themeIcon = '🪔';
        let themeLabel = 'Diwali Special Offer';
        if (theme === 'christmas') { themeIcon = '🎄'; themeLabel = 'Christmas Special'; }
        else if (theme === 'new_year') { themeIcon = '🎆'; themeLabel = 'New Year 2026 Celebration'; }
        else if (theme === 'pongal') { themeIcon = '🌾'; themeLabel = 'Pongal Harvest Festival'; }
        else if (theme === 'custom') { themeIcon = '✨'; themeLabel = 'Limited Time Exclusive'; }

        modalWrap.innerHTML = `
          <div class="gw-fest-popup gw-fest-popup--${theme}" id="gwFestPopupModal" role="dialog" aria-modal="true" aria-labelledby="gwFestHeading">
            <button type="button" class="gw-fest-close-btn" id="gwFestCloseBtn" aria-label="Close festive popup">&#10005;</button>

            <div class="gw-fest-badge">
              <span>${themeIcon}</span>
              <span>${themeLabel}</span>
            </div>

            <h2 class="gw-fest-heading" id="gwFestHeading">${this.config.heading}</h2>
            ${this.config.subtitle ? `<div class="gw-fest-subtitle">${this.config.subtitle}</div>` : ''}

            ${imageSrc ? `
              <div class="gw-fest-artwork">
                <img src="${imageSrc}" alt="${this.config.heading}" />
              </div>
            ` : ''}

            <p class="gw-fest-desc">${this.config.description}</p>

            ${this.config.discountDetails ? `
              <div class="gw-fest-discount-bar">
                <span class="gw-fest-discount-text">✨ ${this.config.discountDetails} ✨</span>
              </div>
            ` : ''}

            ${productCardHtml}

            <a href="${destinationUrl}" class="gw-fest-cta-btn" id="gwFestCtaBtn">
              <span>${this.config.ctaButtonText || 'Shop Festive Specials'}</span>
              <span aria-hidden="true">&rarr;</span>
            </a>

            <button type="button" class="gw-fest-skip-btn" id="gwFestSkipBtn">Continue to website</button>
          </div>
        `;
        root.appendChild(modalWrap);
      }

      container.appendChild(root);
      this.activeRoot = root;

      // Lock body scroll
      document.body.classList.add('gw-fest-locked');

      // Animate backdrop in
      requestAnimationFrame(() => {
        backdrop.classList.add('is-visible');
      });

      // Bind closing handlers
      this.bindEvents();
    },

    resolveAssetUrl: function (url, basePrefix) {
      if (!url) return '';
      if (url.startsWith('http://') || url.startsWith('https://') || url.startsWith('data:')) return url;
      return `${basePrefix}${url.replace(/^\/+/, '')}`;
    },

    resolveLink: function (link, basePrefix) {
      if (!link) return `${basePrefix}index.html#bestsellers-section`;
      if (link.startsWith('http://') || link.startsWith('https://') || link.startsWith('#')) return link;
      return `${basePrefix}${link.replace(/^\/+/, '')}`;
    },

    bindEvents: function () {
      const closeBtn = document.querySelector('#gwFestCloseBtn');
      const skipBtn = document.querySelector('#gwFestSkipBtn');
      const ctaBtn = document.querySelector('#gwFestCtaBtn');

      const handleClose = () => {
        this.closeCelebration();
      };

      if (closeBtn) closeBtn.addEventListener('click', handleClose);
      if (skipBtn) skipBtn.addEventListener('click', handleClose);
      if (ctaBtn) {
        ctaBtn.addEventListener('click', () => {
          this.markAsSeen();
          this.destroy();
        });
      }

      // Close on ESC key
      this.escHandler = (e) => {
        if (e.key === 'Escape') handleClose();
      };
      window.addEventListener('keydown', this.escHandler);

      // Close on backdrop click outside popup
      const modalWrap = document.querySelector('.gw-fest-modal-wrapper');
      if (modalWrap) {
        modalWrap.addEventListener('click', (e) => {
          if (e.target === modalWrap) handleClose();
        });
      }
    },

    revealPopup: function () {
      const popup = document.querySelector('#gwFestPopupModal');
      if (popup) {
        popup.classList.add('is-open');
      }
    },

    closeCelebration: function () {
      this.markAsSeen();

      const popup = document.querySelector('#gwFestPopupModal');
      const backdrop = document.querySelector('.gw-fest-backdrop');

      if (popup) popup.classList.add('is-closing');
      if (backdrop) backdrop.classList.remove('is-visible');

      setTimeout(() => {
        this.destroy();
      }, 350);
    },

    destroy: function () {
      this.stopParticleEngine();

      if (this.escHandler) {
        window.removeEventListener('keydown', this.escHandler);
        this.escHandler = null;
      }

      if (this.activeRoot && this.activeRoot.parentNode) {
        this.activeRoot.parentNode.removeChild(this.activeRoot);
      }
      this.activeRoot = null;
      this.canvas = null;
      this.ctx = null;

      document.body.classList.remove('gw-fest-locked');
    },

    // ------------------------------------------------------------------------
    // Realistic 60 FPS HTML5 Canvas Fireworks & Particle Engine
    // ------------------------------------------------------------------------
    startParticleEngine: function () {
      if (!this.canvas || !this.ctx) return;

      this.isRunning = true;
      this.particles = [];
      this.rockets = [];
      this.confetti = [];
      this.snowflakes = [];
      this.startTime = performance.now();

      const theme = this.config.theme || 'diwali';
      const durationMs = (this.config.animationDuration || 4) * 1000;

      // Seed snowflakes if Christmas
      if (theme === 'christmas') {
        const count = Math.min(100, Math.floor(window.innerWidth / 12));
        for (let i = 0; i < count; i++) {
          this.snowflakes.push(this.createSnowflake());
        }
      }

      const loop = (now) => {
        if (!this.isRunning) return;

        const elapsed = now - this.startTime;
        this.updateAndDraw(elapsed, theme);

        // Auto stop particle generation after animationDuration
        if (elapsed > durationMs && this.particles.length === 0 && this.rockets.length === 0 && this.confetti.length === 0) {
          // If christmas, keep gentle snow drifting behind popup, otherwise end loop
          if (theme !== 'christmas') {
            this.stopParticleEngine();
            return;
          }
        }

        this.animId = requestAnimationFrame(loop);
      };

      this.animId = requestAnimationFrame(loop);

      // Periodically spawn rockets or confetti during active duration
      this.spawnTimer = setInterval(() => {
        if (!this.isRunning) return;
        const elapsed = performance.now() - this.startTime;
        if (elapsed < durationMs) {
          if (theme === 'diwali' || theme === 'new_year' || theme === 'custom' || theme === 'pongal') {
            this.launchRocket(theme);
            if (theme === 'new_year') {
              this.burstConfettiCannon();
            }
          }
        }
      }, 550);
    },

    stopParticleEngine: function () {
      this.isRunning = false;
      if (this.animId) {
        cancelAnimationFrame(this.animId);
        this.animId = null;
      }
      if (this.spawnTimer) {
        clearInterval(this.spawnTimer);
        this.spawnTimer = null;
      }
    },

    resizeCanvas: function () {
      if (!this.canvas) return;
      const dpr = Math.min(2, window.devicePixelRatio || 1);
      const w = this.canvas.parentElement ? this.canvas.parentElement.clientWidth : window.innerWidth;
      const h = this.canvas.parentElement ? this.canvas.parentElement.clientHeight : window.innerHeight;

      this.canvas.width = w * dpr;
      this.canvas.height = h * dpr;
      if (this.ctx) {
        this.ctx.setTransform(1, 0, 0, 1, 0, 0);
        this.ctx.scale(dpr, dpr);
      }
    },

    getThemePalettes: function (theme) {
      if (theme === 'diwali') {
        return ['#ffd700', '#f59e0b', '#ea580c', '#ef4444', '#10b981', '#fef08a'];
      } else if (theme === 'christmas') {
        return ['#22c55e', '#ef4444', '#facc15', '#ffffff', '#38bdf8'];
      } else if (theme === 'new_year') {
        return ['#a855f7', '#ec4899', '#06b6d4', '#eab308', '#ffffff', '#f43f5e'];
      } else if (theme === 'pongal') {
        return ['#f59e0b', '#d97706', '#ea580c', '#84cc16', '#ffffff', '#fde047'];
      }
      return ['#f59e0b', '#ea580c', '#22c55e', '#3b82f6', '#f43f5e', '#ffffff'];
    },

    launchRocket: function (theme) {
      if (!this.canvas) return;
      const w = this.canvas.clientWidth || window.innerWidth;
      const h = this.canvas.clientHeight || window.innerHeight;
      const colors = this.getThemePalettes(theme);

      const startX = w * (0.2 + Math.random() * 0.6);
      const targetX = startX + (Math.random() - 0.5) * 160;
      const targetY = h * (0.15 + Math.random() * 0.4);

      this.rockets.push({
        x: startX,
        y: h,
        targetX,
        targetY,
        vx: (targetX - startX) / 28,
        vy: -Math.sqrt(2 * 0.18 * (h - targetY)),
        color: colors[Math.floor(Math.random() * colors.length)],
        trail: [],
        theme
      });
    },

    explodeRocket: function (rocket) {
      const count = Math.min(80, Math.floor(window.innerWidth / 15));
      const colors = this.getThemePalettes(rocket.theme);

      for (let i = 0; i < count; i++) {
        const angle = Math.random() * Math.PI * 2;
        const speed = 1.8 + Math.random() * 6.5;
        this.particles.push({
          x: rocket.x,
          y: rocket.y,
          vx: Math.cos(angle) * speed,
          vy: Math.sin(angle) * speed,
          alpha: 1,
          decay: 0.012 + Math.random() * 0.018,
          color: colors[Math.floor(Math.random() * colors.length)],
          size: 2 + Math.random() * 2.5,
          gravity: 0.09,
          drag: 0.965,
          sparkle: Math.random() > 0.4
        });
      }
    },

    burstConfettiCannon: function () {
      if (!this.canvas) return;
      const w = this.canvas.clientWidth || window.innerWidth;
      const h = this.canvas.clientHeight || window.innerHeight;
      const colors = ['#f43f5e', '#a855f7', '#06b6d4', '#eab308', '#22c55e', '#ffffff'];

      // Burst from bottom-left and bottom-right
      const origins = [{ x: 40, angle: -Math.PI / 4 }, { x: w - 40, angle: -Math.PI * 0.75 }];

      origins.forEach(origin => {
        for (let i = 0; i < 35; i++) {
          const spread = (Math.random() - 0.5) * 0.6;
          const speed = 7 + Math.random() * 8;
          this.confetti.push({
            x: origin.x,
            y: h - 20,
            vx: Math.cos(origin.angle + spread) * speed,
            vy: Math.sin(origin.angle + spread) * speed,
            width: 7 + Math.random() * 5,
            height: 12 + Math.random() * 7,
            rotation: Math.random() * 360,
            rotSpeed: (Math.random() - 0.5) * 12,
            color: colors[Math.floor(Math.random() * colors.length)],
            alpha: 1,
            decay: 0.008 + Math.random() * 0.009,
            gravity: 0.16
          });
        }
      });
    },

    createSnowflake: function () {
      const w = this.canvas ? (this.canvas.clientWidth || window.innerWidth) : window.innerWidth;
      const h = this.canvas ? (this.canvas.clientHeight || window.innerHeight) : window.innerHeight;

      return {
        x: Math.random() * w,
        y: Math.random() * h,
        radius: 1.5 + Math.random() * 2.8,
        density: Math.random(),
        vx: (Math.random() - 0.5) * 0.8,
        vy: 0.8 + Math.random() * 1.6,
        alpha: 0.4 + Math.random() * 0.6
      };
    },

    updateAndDraw: function (elapsed, theme) {
      const ctx = this.ctx;
      if (!ctx || !this.canvas) return;

      const w = this.canvas.clientWidth || window.innerWidth;
      const h = this.canvas.clientHeight || window.innerHeight;

      ctx.clearRect(0, 0, w, h);

      // 1. Rockets
      for (let i = this.rockets.length - 1; i >= 0; i--) {
        const r = this.rockets[i];
        r.x += r.vx;
        r.y += r.vy;
        r.vy += 0.18;

        r.trail.push({ x: r.x, y: r.y });
        if (r.trail.length > 5) r.trail.shift();

        // Draw rocket trail
        ctx.strokeStyle = r.color;
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        for (let j = 0; j < r.trail.length; j++) {
          const pt = r.trail[j];
          if (j === 0) ctx.moveTo(pt.x, pt.y);
          else ctx.lineTo(pt.x, pt.y);
        }
        ctx.stroke();

        if (r.vy >= 0 || r.y <= r.targetY) {
          this.explodeRocket(r);
          this.rockets.splice(i, 1);
        }
      }

      // 2. Explosion Particles
      for (let i = this.particles.length - 1; i >= 0; i--) {
        const p = this.particles[i];
        p.vx *= p.drag;
        p.vy = p.vy * p.drag + p.gravity;
        p.x += p.vx;
        p.y += p.vy;
        p.alpha -= p.decay;

        if (p.alpha <= 0) {
          this.particles.splice(i, 1);
          continue;
        }

        ctx.save();
        ctx.globalAlpha = p.sparkle && Math.random() > 0.4 ? p.alpha * 0.4 : p.alpha;
        ctx.fillStyle = p.color;
        ctx.shadowColor = p.color;
        ctx.shadowBlur = 8;
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
      }

      // 3. Confetti Ribbons
      for (let i = this.confetti.length - 1; i >= 0; i--) {
        const c = this.confetti[i];
        c.vy += c.gravity;
        c.x += c.vx;
        c.y += c.vy;
        c.rotation += c.rotSpeed;
        c.alpha -= c.decay;

        if (c.alpha <= 0 || c.y > h + 20) {
          this.confetti.splice(i, 1);
          continue;
        }

        ctx.save();
        ctx.globalAlpha = c.alpha;
        ctx.translate(c.x, c.y);
        ctx.rotate((c.rotation * Math.PI) / 180);
        ctx.fillStyle = c.color;
        ctx.fillRect(-c.width / 2, -c.height / 2, c.width, c.height);
        ctx.restore();
      }

      // 4. Snowfall (Christmas)
      if (theme === 'christmas') {
        for (let i = 0; i < this.snowflakes.length; i++) {
          const s = this.snowflakes[i];
          s.y += s.vy;
          s.x += Math.sin(s.density + elapsed * 0.001) * 0.8;

          if (s.y > h) {
            s.y = -5;
            s.x = Math.random() * w;
          }

          ctx.save();
          ctx.globalAlpha = s.alpha;
          ctx.fillStyle = '#ffffff';
          ctx.beginPath();
          ctx.arc(s.x, s.y, s.radius, 0, Math.PI * 2);
          ctx.fill();
          ctx.restore();
        }
      }
    },

    // ------------------------------------------------------------------------
    // Live Admin Simulation Mode
    // ------------------------------------------------------------------------
    runSimulation: function (customConfig, container) {
      this.destroy();
      this.config = Object.assign({}, customConfig);

      const target = container || document.body;
      const isIntro = this.config.introAnimationEnabled;
      const isPopup = this.config.promotionalPopupEnabled;

      this.buildDOM(target, isIntro, isPopup);

      if (isIntro) {
        this.startParticleEngine();
      }

      const delayMs = isIntro ? (this.config.popupDelay || 2) * 1000 : 200;
      setTimeout(() => {
        this.revealPopup();
      }, delayMs);
    }
  };

  // Expose to window
  window.FestivalCelebration = FestivalCelebration;

  // Auto initialize on site load
  FestivalCelebration.init();

})(window, document);
