const menuButton = document.querySelector('.nav-toggle');
const siteNav = document.querySelector('#site-nav');
const backTop = document.querySelector('.back-top');
const productionTrack = document.querySelector('#productionTrack');

document.querySelectorAll('.hero-video, .closing-video').forEach(video => {
  video.muted = true;
  video.loop = true;
  video.autoplay = true;
  video.addEventListener('ended', () => {
    video.currentTime = 0;
    video.play().catch(() => {});
  });
  video.play().catch(() => {});
});

function createProductionGroup(duplicate = false) {
  const group = document.createElement('div');
  group.className = 'production-group';
  if (duplicate) group.setAttribute('aria-hidden', 'true');

  window.HARK_PRODUCTIONS.forEach((production, index) => {
    const hasVideo = typeof production.videoUrl === 'string' && /^https?:\/\//i.test(production.videoUrl.trim());
    const card = document.createElement(hasVideo ? 'a' : 'article');
    if (hasVideo) {
      card.href = production.videoUrl.trim();
      card.target = '_blank';
      card.rel = 'noopener noreferrer';
      if (duplicate) card.tabIndex = -1;
    } else if (!duplicate) {
      card.tabIndex = 0;
    }
    card.className = `production-item production-tone-${index % 5}`;
    card.dataset.productionIndex = String(index);
    card.setAttribute('aria-label', `${production.title}, ${production.category}`);

    const fallback = document.createElement('span');
    fallback.className = 'item-fallback';
    fallback.setAttribute('aria-hidden', 'true');
    fallback.textContent = production.mark || production.title.slice(0, 1).toUpperCase();

    if (production.image) {
      const image = document.createElement('img');
      image.src = production.image;
      image.alt = '';
      image.loading = 'lazy';
      image.addEventListener('error', () => card.classList.add('image-unavailable'), { once: true });
      card.append(image);
    } else {
      card.classList.add('image-unavailable');
    }

    const shade = document.createElement('span');
    shade.className = 'item-shade';
    shade.setAttribute('aria-hidden', 'true');

    const caption = document.createElement('span');
    caption.className = 'item-caption';
    const title = document.createElement('span');
    title.className = 'item-title';
    title.textContent = production.title;
    const category = document.createElement('span');
    category.className = 'item-category';
    category.textContent = production.category;
    const description = document.createElement('span');
    description.className = 'item-description';
    description.textContent = production.description;
    caption.append(title, category, description);
    if (production.note) {
      const note = document.createElement('span');
      note.className = 'item-note';
      note.textContent = production.note;
      caption.append(note);
    }
    if (hasVideo) {
      const watch = document.createElement('span');
      watch.className = 'item-watch-link';
      watch.textContent = 'Watch film ↗';
      caption.append(watch);
    }

    card.append(fallback, shade, caption);
    group.append(card);
  });

  return group;
}

if (productionTrack && window.HARK_PRODUCTIONS?.length) {
  productionTrack.append(createProductionGroup(), createProductionGroup(true));

  productionTrack.addEventListener('pointerover', event => {
    const card = event.target.closest('.production-item');
    if (card) {
      selectProduction(card.dataset.productionIndex);
      productionTrack.closest('.production-marquee').classList.add('is-paused');
    }
  });

  productionTrack.addEventListener('pointerout', event => {
    const card = event.target.closest('.production-item');
    if (card && !card.contains(event.relatedTarget)) {
      clearProduction(card.dataset.productionIndex);
      if (!event.relatedTarget?.closest?.('.production-item')) productionTrack.closest('.production-marquee').classList.remove('is-paused');
    }
  });

  productionTrack.addEventListener('focusin', event => {
    const card = event.target.closest('.production-item');
    if (card) {
      selectProduction(card.dataset.productionIndex);
      productionTrack.closest('.production-marquee').classList.add('is-paused');
    }
  });

  productionTrack.addEventListener('focusout', event => {
    const card = event.target.closest('.production-item');
    if (card && !card.contains(event.relatedTarget)) {
      clearProduction(card.dataset.productionIndex);
      if (!event.relatedTarget?.closest?.('.production-item')) productionTrack.closest('.production-marquee').classList.remove('is-paused');
    }
  });
}

function selectProduction(index) {
  productionTrack.querySelectorAll('.production-item').forEach(card => {
    card.classList.toggle('is-selected', card.dataset.productionIndex === index);
  });
}

function clearProduction(index) {
  productionTrack.querySelectorAll('.production-item').forEach(card => {
    if (card.dataset.productionIndex === index) card.classList.remove('is-selected');
  });
}

menuButton.addEventListener('click', () => {
  const open = menuButton.getAttribute('aria-expanded') !== 'true';
  menuButton.setAttribute('aria-expanded', String(open));
  siteNav.classList.toggle('open', open);
  document.body.classList.toggle('menu-open', open);
});

siteNav.addEventListener('click', event => {
  if (!event.target.closest('a')) return;
  menuButton.setAttribute('aria-expanded', 'false');
  siteNav.classList.remove('open');
  document.body.classList.remove('menu-open');
});

window.addEventListener('scroll', () => {
  backTop.classList.toggle('visible', window.scrollY > 500);
}, { passive: true });

backTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
