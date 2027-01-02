/**
 * HearthWrite 1-Click Quote Selection Pill & Clay Quote Share Cards (Wave 4B).
 *
 * Pure client-side module enqueued on singular chapter views:
 * - Detects 15..320 char selections anchored inside .hw-chapter-body
 * - Floating Clay pill (.hw-quote-pill): "Quote in comment" & "Share quote card"
 * - Lightweight Clay modal (.hw-quote-modal) with live 1200x675 Canvas2D card
 *   styled from live computed CSS custom properties, Spoiler veil toggle,
 *   PNG download, and Clipboard image copy with graceful fallback.
 */
(function () {
  'use strict';

  var MIN_QUOTE_LEN = 15;
  var MAX_QUOTE_LEN = 320;
  var CARD_W = 1200;
  var CARD_H = 675;

  var pillEl = null;
  var modalEl = null;
  var canvasEl = null;
  var spoilerBtn = null;
  var copyBtn = null;
  var downloadBtn = null;
  var statusEl = null;

  var activeQuote = '';
  var activeChapterEl = null;
  var spoilerVeilOn = false;
  var selectionTimer = null;
  var lastFocusedEl = null;
  var statusTimer = null;

  function isIgnoredTarget(node) {
    var el = node && node.nodeType === 1 ? node : node && node.parentElement;
    if (!el || typeof el.closest !== 'function') {
      return true;
    }
    if (
      el.closest(
        'input, textarea, select, button, [contenteditable="true"], .hw-reader-discussion, [data-reader-discussion], .hw-chapter-discussion, .hw-para-thread-box, .hw-quote-pill, .hw-quote-modal'
      )
    ) {
      return true;
    }
    return false;
  }

  function findChapterBody(node) {
    var el = node && node.nodeType === 1 ? node : node && node.parentElement;
    if (!el || typeof el.closest !== 'function') {
      return null;
    }
    return el.closest('.hw-chapter-body');
  }

  function normalizeQuoteText(raw) {
    return String(raw || '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function readLiveSelection() {
    var sel = window.getSelection ? window.getSelection() : null;
    if (!sel || sel.isCollapsed || sel.rangeCount < 1) {
      return null;
    }
    if (isIgnoredTarget(sel.anchorNode) || isIgnoredTarget(sel.focusNode)) {
      return null;
    }
    var anchorBody = findChapterBody(sel.anchorNode);
    var focusBody = findChapterBody(sel.focusNode);
    if (!anchorBody || !focusBody || anchorBody !== focusBody) {
      return null;
    }
    var range = sel.getRangeAt(0);
    if (!anchorBody.contains(range.commonAncestorContainer)) {
      return null;
    }
    var text = normalizeQuoteText(sel.toString());
    if (text.length < MIN_QUOTE_LEN || text.length > MAX_QUOTE_LEN) {
      return null;
    }
    var rect = range.getBoundingClientRect();
    if (!rect || (rect.width === 0 && rect.height === 0)) {
      var rects = range.getClientRects();
      if (!rects || rects.length === 0) {
        return null;
      }
      rect = rects[0];
    }
    var chapterEl = anchorBody.closest('.hw-reader-chapter, [data-hw-stream-chapter]') || anchorBody;
    return {
      text: text,
      rect: rect,
      chapterEl: chapterEl
    };
  }

  function ensurePill() {
    if (pillEl) {
      return pillEl;
    }
    var pill = document.createElement('div');
    pill.className = 'hw-quote-pill';
    pill.setAttribute('role', 'toolbar');
    pill.setAttribute('aria-label', 'Quote actions');
    pill.hidden = true;

    var btnComment = document.createElement('button');
    btnComment.type = 'button';
    btnComment.className = 'hw-quote-pill__btn';
    btnComment.setAttribute('data-hw-quote-comment', '');
    btnComment.textContent = 'Quote in comment';

    var sep = document.createElement('span');
    sep.className = 'hw-quote-pill__sep';
    sep.setAttribute('aria-hidden', 'true');

    var btnShare = document.createElement('button');
    btnShare.type = 'button';
    btnShare.className = 'hw-quote-pill__btn hw-quote-pill__btn--primary';
    btnShare.setAttribute('data-hw-quote-share', '');
    btnShare.textContent = 'Share quote card';

    pill.appendChild(btnComment);
    pill.appendChild(sep);
    pill.appendChild(btnShare);

    pill.addEventListener('mousedown', function (e) {
      e.preventDefault();
    });
    btnComment.addEventListener('click', function () {
      var q = activeQuote;
      var ch = activeChapterEl;
      hidePill();
      if (q) {
        insertQuoteInComment(q, ch);
      }
    });
    btnShare.addEventListener('click', function () {
      var q = activeQuote;
      var ch = activeChapterEl;
      hidePill();
      if (q) {
        openQuoteModal(q, ch);
      }
    });

    document.body.appendChild(pill);
    pillEl = pill;
    return pillEl;
  }

  function hidePill() {
    if (pillEl) {
      pillEl.hidden = true;
    }
  }

  function positionPill(rect) {
    var pill = ensurePill();
    pill.hidden = false;
    pill.style.left = '0px';
    pill.style.top = '0px';

    var pw = pill.offsetWidth || 260;
    var ph = pill.offsetHeight || 40;
    var margin = 12;
    var gap = 10;

    var left = rect.left + rect.width / 2 - pw / 2;
    left = Math.max(margin, Math.min(window.innerWidth - pw - margin, left));

    var top = rect.top - ph - gap;
    if (top < margin) {
      top = Math.min(window.innerHeight - ph - margin, rect.bottom + gap);
    }

    pill.style.left = Math.round(left) + 'px';
    pill.style.top = Math.round(top) + 'px';
  }

  function updatePillFromSelection() {
    if (modalEl && !modalEl.hidden) {
      hidePill();
      return;
    }
    var info = readLiveSelection();
    if (!info) {
      hidePill();
      return;
    }
    activeQuote = info.text;
    activeChapterEl = info.chapterEl;
    positionPill(info.rect);
  }

  function scheduleSelectionCheck() {
    if (selectionTimer) {
      window.clearTimeout(selectionTimer);
    }
    selectionTimer = window.setTimeout(updatePillFromSelection, 70);
  }

  function insertQuoteInComment(quote, chapterEl) {
    var scope = chapterEl && typeof chapterEl.querySelector === 'function' ? chapterEl : document;
    var disc =
      scope.querySelector('[data-reader-discussion], .hw-reader-discussion, [data-chapter-discussion]') ||
      document.querySelector('[data-reader-discussion], .hw-reader-discussion, [data-chapter-discussion]');
    if (!disc) {
      return;
    }

    var panel = disc.querySelector('[data-discussion-panel]');
    if (panel && panel.hidden) {
      var toggle = disc.querySelector('[data-discussion-toggle]');
      if (toggle) {
        toggle.click();
      }
      if (panel.hidden) {
        panel.hidden = false;
        disc.querySelectorAll('[data-discussion-toggle]').forEach(function (btn) {
          btn.setAttribute('aria-expanded', 'true');
        });
      }
    }

    var textarea = disc.querySelector(
      '[data-discussion-compose], [data-discussion-form] textarea, [data-chapter-comment-form] textarea, textarea'
    );
    if (!textarea) {
      return;
    }

    var snippet = '> "' + quote + '"\n\n';
    var existing = String(textarea.value || '');
    if (existing.trim() === '') {
      textarea.value = snippet;
    } else {
      var prefix = existing.endsWith('\n') ? '\n' : '\n\n';
      textarea.value = existing + prefix + snippet;
    }

    try {
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    } catch (_e) {
      // Ignore synthetic event failure in older browsers.
    }

    if (typeof textarea.scrollIntoView === 'function') {
      textarea.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    window.setTimeout(function () {
      textarea.focus();
      if (typeof textarea.setSelectionRange === 'function') {
        var end = textarea.value.length;
        textarea.setSelectionRange(end, end);
      }
    }, 60);
  }

  function resolveStoryMeta(chapterEl) {
    var cfg = window.HearthWriteQuoteCardConfig || {};
    var root = document.querySelector('.hw-chapter-reader[data-hw-story-title], [data-hw-chapter-layout-v1]');
    var storyLink = document.querySelector('.hw-rd-sheet__story[href]');

    var storyTitle =
      String(cfg.storyTitle || '').trim() ||
      (root ? String(root.getAttribute('data-hw-story-title') || '').trim() : '') ||
      (chapterEl ? String(chapterEl.getAttribute('data-chapter-title') || '').trim() : '') ||
      String(document.title || '').replace(/\s*[-|–—]\s*HearthWrite.*$/i, '').trim();

    var authorName = String(cfg.authorName || '').trim();
    if (!authorName) {
      var authorMeta = document.querySelector('meta[name="author"]');
      if (authorMeta && authorMeta.getAttribute('content')) {
        authorName = String(authorMeta.getAttribute('content')).trim();
      }
    }

    var storyUrl =
      String(cfg.storyUrl || '').trim() ||
      (storyLink ? String(storyLink.getAttribute('href') || '').trim() : '') ||
      window.location.href;

    return {
      storyTitle: storyTitle || 'HearthWrite',
      authorName: authorName || 'HearthWrite',
      storyUrl: storyUrl
    };
  }

  function formatDisplayUrl(rawUrl) {
    var s = String(rawUrl || '').trim();
    if (!s) {
      return 'hearthwrite.com';
    }
    try {
      var parsed = new URL(s, window.location.origin);
      var path = parsed.pathname.replace(/\/+$/, '');
      var display = parsed.host + path;
      if (display.length > 52) {
        return display.slice(0, 49) + '…';
      }
      return display;
    } catch (_e) {
      return s.replace(/^https?:\/\//i, '').replace(/\/+$/, '').slice(0, 52);
    }
  }

  function slugifyFilename(str) {
    var slug = String(str || 'quote')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 48);
    return slug || 'quote';
  }

  function readCssTokens() {
    var docStyle = window.getComputedStyle(document.documentElement);
    var readerEl = document.querySelector('.hw-chapter-reader');
    var readerStyle = readerEl ? window.getComputedStyle(readerEl) : docStyle;

    function tok(name, altName) {
      var val = readerStyle.getPropertyValue(name).trim();
      if (!val) {
        val = docStyle.getPropertyValue(name).trim();
      }
      if (!val && altName) {
        val = readerStyle.getPropertyValue(altName).trim() || docStyle.getPropertyValue(altName).trim();
      }
      return val;
    }

    return {
      room: tok('--room', '--hw-clay-room') || 'canvas',
      surface: tok('--surface', '--hw-clay-surface') || tok('--room') || 'canvas',
      well: tok('--well', '--hw-clay-well') || tok('--room') || 'canvas',
      text: tok('--text', '--hw-clay-text') || 'canvastext',
      prose: tok('--rd-prose', '--text') || 'canvastext',
      muted: tok('--muted', '--hw-clay-muted') || 'graytext',
      accent: tok('--cbtn', '--hw-clay-cbtn') || tok('--clink') || 'canvastext',
      accentHi: tok('--cbtn-hi', '--pri-top') || tok('--cbtn') || 'canvastext',
      link: tok('--clink', '--hw-clay-link') || tok('--cbtn') || 'canvastext',
      line: tok('--cline', '--hw-clay-line') || 'graytext',
      disp: tok('--disp', '--hw-clay-disp') || '"Cormorant Garamond", Lora, serif',
      acc: tok('--acc', '--hw-clay-acc') || 'Lora, serif',
      ui: tok('--ui', '--hw-clay-ui') || '"DM Sans", sans-serif'
    };
  }

  function wrapLines(ctx, text, maxWidth, maxLines) {
    var words = String(text || '').split(/\s+/);
    var lines = [];
    var current = '';

    for (var i = 0; i < words.length; i++) {
      var word = words[i];
      var candidate = current ? current + ' ' + word : word;
      if (ctx.measureText(candidate).width <= maxWidth || !current) {
        current = candidate;
      } else {
        lines.push(current);
        current = word;
        if (lines.length >= maxLines) {
          break;
        }
      }
    }
    if (current && lines.length < maxLines) {
      lines.push(current);
    }

    if (lines.length === maxLines && words.join(' ').length > lines.join(' ').length) {
      var last = lines[maxLines - 1];
      while (last.length > 4 && ctx.measureText(last + '…').width > maxWidth) {
        last = last.slice(0, -1).trim();
      }
      lines[maxLines - 1] = last + '…';
    }
    return lines;
  }

  function drawRoundedRect(ctx, x, y, w, h, r) {
    var radius = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
    ctx.lineTo(x + w, y + h - radius);
    ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
    ctx.lineTo(x + radius, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.closePath();
  }

  function renderQuoteCardCanvas() {
    if (!canvasEl) {
      return;
    }
    var ctx = canvasEl.getContext('2d');
    if (!ctx) {
      return;
    }

    var t = readCssTokens();
    var meta = resolveStoryMeta(activeChapterEl);
    var quote = activeQuote;

    ctx.clearRect(0, 0, CARD_W, CARD_H);

    // Walnut Clay ground gradient
    var bgGrad = ctx.createLinearGradient(0, 0, CARD_W, CARD_H);
    bgGrad.addColorStop(0, t.room);
    bgGrad.addColorStop(1, t.surface);
    ctx.fillStyle = bgGrad;
    ctx.fillRect(0, 0, CARD_W, CARD_H);

    // Inner bookplate card surface
    var padX = 56;
    var padY = 48;
    var innerW = CARD_W - padX * 2;
    var innerH = CARD_H - padY * 2;

    drawRoundedRect(ctx, padX, padY, innerW, innerH, 16);
    ctx.fillStyle = t.surface;
    ctx.fill();
    ctx.lineWidth = 2;
    ctx.strokeStyle = t.line;
    ctx.stroke();

    // Accent top rule + left bookmark bar
    ctx.save();
    drawRoundedRect(ctx, padX, padY, innerW, innerH, 16);
    ctx.clip();
    var ruleGrad = ctx.createLinearGradient(padX, padY, padX + innerW, padY);
    ruleGrad.addColorStop(0, t.accentHi);
    ruleGrad.addColorStop(1, t.accent);
    ctx.fillStyle = ruleGrad;
    ctx.fillRect(padX, padY, innerW, 6);
    ctx.fillRect(padX, padY, 6, innerH);
    ctx.restore();

    // Story title in Cormorant Garamond
    var contentX = padX + 64;
    var contentW = innerW - 128;
    ctx.fillStyle = t.text;
    ctx.font = '600 38px ' + t.disp;
    ctx.textBaseline = 'top';
    var titleLines = wrapLines(ctx, meta.storyTitle, contentW - 72, 1);
    ctx.fillText(titleLines[0] || meta.storyTitle, contentX, padY + 46);

    // Subtle accent divider under title
    ctx.fillStyle = t.accent;
    ctx.fillRect(contentX, padY + 100, 68, 3);

    // Decorative opening quotation mark
    ctx.save();
    ctx.globalAlpha = 0.22;
    ctx.fillStyle = t.accent;
    ctx.font = '700 132px ' + t.disp;
    ctx.fillText('\u201C', contentX - 18, padY + 106);
    ctx.restore();

    // Quote text in Lora italic (auto-sized & auto-wrapped)
    var qSize = 34;
    var qMaxLines = 6;
    if (quote.length > 230) {
      qSize = 26;
      qMaxLines = 8;
    } else if (quote.length > 150) {
      qSize = 30;
      qMaxLines = 7;
    }
    var qLineH = Math.round(qSize * 1.48);
    ctx.font = 'italic 400 ' + qSize + 'px ' + t.acc;
    var quoteText = '\u201C' + quote + '\u201D';
    var quoteLines = wrapLines(ctx, quoteText, contentW, qMaxLines);

    var quoteAreaTop = padY + 140;
    var quoteAreaBottom = padY + innerH - 124;
    var blockH = quoteLines.length * qLineH;
    var startY = quoteAreaTop + Math.max(0, Math.round((quoteAreaBottom - quoteAreaTop - blockH) / 2));

    ctx.fillStyle = t.prose;
    for (var i = 0; i < quoteLines.length; i++) {
      ctx.fillText(quoteLines[i], contentX, startY + i * qLineH);
    }

    // Optional Spoiler veil overlay across quote block
    if (spoilerVeilOn) {
      ctx.save();
      var veilY = Math.max(quoteAreaTop - 8, startY - 18);
      var veilH = Math.min(quoteAreaBottom - veilY + 12, blockH + 36);
      drawRoundedRect(ctx, contentX - 16, veilY, contentW + 32, veilH, 12);
      ctx.globalAlpha = 0.94;
      ctx.fillStyle = t.well;
      ctx.fill();

      ctx.globalAlpha = 1;
      ctx.lineWidth = 2;
      ctx.strokeStyle = t.accent;
      ctx.stroke();

      // Warning stamp pill centered in veil
      var stampText = 'SPOILER VEIL';
      ctx.font = '700 18px ' + t.ui;
      var stampW = ctx.measureText(stampText).width + 44;
      var stampH = 44;
      var stampX = contentX + (contentW - stampW) / 2;
      var stampY = veilY + (veilH - stampH) / 2;

      drawRoundedRect(ctx, stampX, stampY, stampW, stampH, 22);
      ctx.fillStyle = t.surface;
      ctx.fill();
      ctx.lineWidth = 2;
      ctx.strokeStyle = t.accent;
      ctx.stroke();

      ctx.fillStyle = t.link;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(stampText, stampX + stampW / 2, stampY + stampH / 2 + 1);
      ctx.restore();
    }

    // Footer rule
    var footerRuleY = padY + innerH - 92;
    ctx.fillStyle = t.line;
    ctx.fillRect(contentX, footerRuleY, contentW, 1);

    // Author byline (left) & Story URL (right)
    var footerTextY = footerRuleY + 28;
    ctx.textBaseline = 'top';
    ctx.textAlign = 'left';
    ctx.fillStyle = t.link;
    ctx.font = '600 22px ' + t.ui;
    ctx.fillText('\u2014 ' + meta.authorName, contentX, footerTextY);

    ctx.textAlign = 'right';
    ctx.fillStyle = t.muted;
    ctx.font = '500 18px ' + t.ui;
    ctx.fillText(formatDisplayUrl(meta.storyUrl), contentX + contentW, footerTextY + 3);
    ctx.textAlign = 'left';
  }

  function showModalStatus(msg) {
    if (!statusEl) {
      return;
    }
    statusEl.textContent = msg;
    if (statusTimer) {
      window.clearTimeout(statusTimer);
    }
    statusTimer = window.setTimeout(function () {
      if (statusEl) {
        statusEl.textContent = '';
      }
    }, 2600);
  }

  function downloadCardPng() {
    if (!canvasEl) {
      return;
    }
    var meta = resolveStoryMeta(activeChapterEl);
    var filename = 'hearthwrite-quote-' + slugifyFilename(meta.storyTitle) + '.png';

    function triggerUrl(url, revoke) {
      var a = document.createElement('a');
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      if (revoke) {
        window.setTimeout(function () {
          URL.revokeObjectURL(url);
        }, 1200);
      }
      showModalStatus('PNG downloaded');
    }

    if (typeof canvasEl.toBlob === 'function') {
      canvasEl.toBlob(function (blob) {
        if (!blob) {
          triggerUrl(canvasEl.toDataURL('image/png'), false);
          return;
        }
        triggerUrl(URL.createObjectURL(blob), true);
      }, 'image/png');
    } else {
      triggerUrl(canvasEl.toDataURL('image/png'), false);
    }
  }

  function copyCardImage() {
    if (!canvasEl) {
      return;
    }
    var meta = resolveStoryMeta(activeChapterEl);
    var fallbackText = '"' + activeQuote + '" — ' + meta.storyTitle + ' (' + meta.storyUrl + ')';

    function fallbackCopyText() {
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        navigator.clipboard
          .writeText(fallbackText)
          .then(function () {
            showModalStatus('Quote copied');
          })
          .catch(function () {
            showModalStatus('Download PNG to share');
          });
      } else {
        showModalStatus('Download PNG to share');
      }
    }

    if (
      !navigator.clipboard ||
      typeof navigator.clipboard.write !== 'function' ||
      typeof window.ClipboardItem !== 'function' ||
      typeof canvasEl.toBlob !== 'function'
    ) {
      fallbackCopyText();
      return;
    }

    canvasEl.toBlob(function (blob) {
      if (!blob) {
        fallbackCopyText();
        return;
      }
      try {
        var item = new window.ClipboardItem({ 'image/png': blob });
        navigator.clipboard
          .write([item])
          .then(function () {
            showModalStatus('Image copied');
          })
          .catch(function () {
            fallbackCopyText();
          });
      } catch (_e) {
        fallbackCopyText();
      }
    }, 'image/png');
  }

  function ensureModal() {
    if (modalEl) {
      return modalEl;
    }

    var wrap = document.createElement('div');
    wrap.className = 'hw-quote-modal';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-labelledby', 'hw-quote-modal-title');
    wrap.hidden = true;

    var scrim = document.createElement('div');
    scrim.className = 'hw-quote-modal__scrim';
    scrim.addEventListener('click', closeQuoteModal);

    var dialog = document.createElement('div');
    dialog.className = 'hw-quote-modal__panel';

    var head = document.createElement('header');
    head.className = 'hw-quote-modal__head';

    var title = document.createElement('h2');
    title.id = 'hw-quote-modal-title';
    title.className = 'hw-quote-modal__title';
    title.textContent = 'Quote card';

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'hw-quote-modal__close';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.textContent = '\u00D7';
    closeBtn.addEventListener('click', closeQuoteModal);

    head.appendChild(title);
    head.appendChild(closeBtn);

    var stage = document.createElement('div');
    stage.className = 'hw-quote-modal__stage';

    canvasEl = document.createElement('canvas');
    canvasEl.className = 'hw-quote-modal__canvas';
    canvasEl.width = CARD_W;
    canvasEl.height = CARD_H;
    stage.appendChild(canvasEl);

    var foot = document.createElement('footer');
    foot.className = 'hw-quote-modal__actions';

    spoilerBtn = document.createElement('button');
    spoilerBtn.type = 'button';
    spoilerBtn.className = 'hw-quote-modal__btn hw-quote-modal__btn--toggle';
    spoilerBtn.setAttribute('aria-pressed', 'false');
    spoilerBtn.textContent = 'Spoiler veil';
    spoilerBtn.addEventListener('click', function () {
      spoilerVeilOn = !spoilerVeilOn;
      spoilerBtn.setAttribute('aria-pressed', spoilerVeilOn ? 'true' : 'false');
      spoilerBtn.classList.toggle('is-active', spoilerVeilOn);
      renderQuoteCardCanvas();
    });

    statusEl = document.createElement('span');
    statusEl.className = 'hw-quote-modal__status';
    statusEl.setAttribute('role', 'status');
    statusEl.setAttribute('aria-live', 'polite');

    copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'hw-quote-modal__btn';
    copyBtn.textContent = 'Copy image';
    copyBtn.addEventListener('click', copyCardImage);

    downloadBtn = document.createElement('button');
    downloadBtn.type = 'button';
    downloadBtn.className = 'hw-quote-modal__btn hw-quote-modal__btn--primary';
    downloadBtn.textContent = 'Download PNG';
    downloadBtn.addEventListener('click', downloadCardPng);

    foot.appendChild(spoilerBtn);
    foot.appendChild(statusEl);
    foot.appendChild(copyBtn);
    foot.appendChild(downloadBtn);

    dialog.appendChild(head);
    dialog.appendChild(stage);
    dialog.appendChild(foot);

    wrap.appendChild(scrim);
    wrap.appendChild(dialog);
    document.body.appendChild(wrap);

    modalEl = wrap;
    return modalEl;
  }

  function openQuoteModal(quote, chapterEl) {
    lastFocusedEl = document.activeElement;
    activeQuote = quote;
    activeChapterEl = chapterEl;
    spoilerVeilOn = false;

    var modal = ensureModal();
    if (spoilerBtn) {
      spoilerBtn.setAttribute('aria-pressed', 'false');
      spoilerBtn.classList.remove('is-active');
    }
    if (statusEl) {
      statusEl.textContent = '';
    }

    modal.hidden = false;
    renderQuoteCardCanvas();
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        if (modalEl && !modalEl.hidden) {
          renderQuoteCardCanvas();
        }
      });
    }
    if (downloadBtn) {
      downloadBtn.focus();
    }
  }

  function closeQuoteModal() {
    if (!modalEl || modalEl.hidden) {
      return;
    }
    modalEl.hidden = true;
    if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
      try {
        lastFocusedEl.focus();
      } catch (_e) {
        // Ignore if element left DOM.
      }
    }
  }

  function bindEvents() {
    document.addEventListener('selectionchange', scheduleSelectionCheck);
    document.addEventListener('mouseup', scheduleSelectionCheck);
    document.addEventListener('touchend', scheduleSelectionCheck);
    document.addEventListener('keyup', function (e) {
      if (e.key === 'Escape') {
        hidePill();
        closeQuoteModal();
        return;
      }
      scheduleSelectionCheck();
    });
    document.addEventListener('mousedown', function (e) {
      if (pillEl && !pillEl.hidden && !pillEl.contains(e.target)) {
        hidePill();
      }
    });
    window.addEventListener('scroll', hidePill, { passive: true });
    window.addEventListener('resize', hidePill, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindEvents);
  } else {
    bindEvents();
  }
})();
