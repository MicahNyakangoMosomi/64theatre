const tabs = [...document.querySelectorAll('.tab')];
const cards = [...document.querySelectorAll('.ticket-card')];
const rail = document.querySelector('#eventRail');
const searchInput = document.querySelector('#searchInput');
let activeCategory = 'all';
let previousStoreScroll = 0;
let selectedQuantities = {};
let currentEvent = null;

function updateCards() {
  const query = searchInput.value.trim().toLowerCase();
  let visible = 0;
  cards.forEach(card => {
    const categoryMatch = activeCategory === 'all' || card.dataset.category === activeCategory;
    const queryMatch = !query || `${card.dataset.title} ${card.dataset.category} ${card.textContent}`.toLowerCase().includes(query);
    const show = categoryMatch && queryMatch;
    card.hidden = !show;
    if (show) visible++;
  });
  document.querySelector('#eventCount').textContent = visible;
  document.querySelector('#noEvents').hidden = visible > 0;
  updateArrows();
}

tabs.forEach(tab => tab.addEventListener('click', () => {
  activeCategory = tab.dataset.tab;
  tabs.forEach(item => item.classList.toggle('active', item === tab));
  updateCards();
  rail.scrollTo({ left: 0, behavior: 'smooth' });
}));

searchInput.addEventListener('input', updateCards);
document.querySelector('#searchForm').addEventListener('submit', event => {
  event.preventDefault();
  document.querySelector('#products').scrollIntoView({ behavior: 'smooth' });
  updateCards();
});

const sortSelect = document.querySelector('#sortEvents');
sortSelect.addEventListener('change', () => {
  const sortMode = sortSelect.value;
  const sorted = [...cards].sort((a, b) => {
    if (sortMode === 'date') return a.dataset.date.localeCompare(b.dataset.date);
    if (sortMode === 'price-asc') return Number(a.dataset.price) - Number(b.dataset.price);
    if (sortMode === 'price-desc') return Number(b.dataset.price) - Number(a.dataset.price);
    return cards.indexOf(a) - cards.indexOf(b);
  });
  sorted.forEach(card => rail.append(card));
  rail.scrollTo({ left: 0, behavior: 'smooth' });
  updateArrows();
});

const previous = document.querySelector('.carousel-arrow.prev');
const next = document.querySelector('.carousel-arrow.next');
function updateArrows() {
  previous.disabled = rail.scrollLeft <= 2;
  next.disabled = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 2;
}
previous.addEventListener('click', () => rail.scrollBy({ left: -326, behavior: 'smooth' }));
next.addEventListener('click', () => rail.scrollBy({ left: 326, behavior: 'smooth' }));
rail.addEventListener('scroll', updateArrows, { passive: true });
window.addEventListener('resize', updateArrows);

const money = amount => `KES ${Number(amount).toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const detailPage = document.querySelector('#eventDetail');
const detailPoster = document.querySelector('#detailPoster');
const ticketOptions = document.querySelector('#ticketOptions');

function createPosterText(parent, text, tagName) {
  const node = document.createElement(tagName);
  text.split('\n').forEach((line, index) => {
    if (index) node.append(document.createElement('br'));
    node.append(document.createTextNode(line));
  });
  parent.append(node);
}

function renderSelection() {
  const summary = document.querySelector('#selectionSummary');
  const selected = currentEvent.tickets
    .map(ticket => ({ ...ticket, quantity: selectedQuantities[ticket.id] || 0 }))
    .filter(ticket => ticket.quantity > 0);
  const count = selected.reduce((total, ticket) => total + ticket.quantity, 0);
  const total = selected.reduce((sum, ticket) => sum + ticket.price * ticket.quantity, 0);
  summary.hidden = count === 0;
  document.querySelector('#selectionCount').textContent = `${count} ${count === 1 ? 'ticket' : 'tickets'} selected`;
  document.querySelector('#selectionBreakdown').textContent = selected.map(ticket => `${ticket.quantity} × ${ticket.name}`).join(' · ');
  document.querySelector('#selectionTotal').textContent = money(total);
}

function renderTicketOptions() {
  ticketOptions.replaceChildren();
  currentEvent.tickets.forEach(ticket => {
    const card = document.createElement('article');
    card.className = 'ticket-option';
    const heading = document.createElement('div');
    heading.className = 'ticket-option-heading';
    const name = document.createElement('h3');
    name.textContent = ticket.name;
    const badge = document.createElement('span');
    badge.className = `sale-badge ${ticket.id === 'student' ? 'student-badge' : ''}`;
    badge.textContent = ticket.badge;
    heading.append(name, badge);
    const description = document.createElement('p');
    description.className = 'ticket-option-description';
    description.textContent = ticket.description;
    const prices = document.createElement('p');
    prices.className = 'ticket-prices';
    const oldPrice = document.createElement('s');
    oldPrice.textContent = money(ticket.originalPrice);
    const currentPrice = document.createElement('strong');
    currentPrice.textContent = money(ticket.price);
    prices.append(oldPrice, currentPrice);
    const controls = document.createElement('div');
    controls.className = 'quantity-controls';
    const minus = document.createElement('button');
    minus.type = 'button';
    minus.className = 'quantity-button minus';
    minus.setAttribute('aria-label', `Remove one ${ticket.name}`);
    minus.textContent = '−';
    const quantity = document.createElement('span');
    quantity.className = 'quantity-value';
    quantity.setAttribute('aria-live', 'polite');
    const plus = document.createElement('button');
    plus.type = 'button';
    plus.className = 'quantity-button plus';
    plus.setAttribute('aria-label', `Add one ${ticket.name}`);
    plus.textContent = '+';
    const updateQuantity = change => {
      const nextQuantity = Math.max(0, Math.min(ticket.maxQuantity, (selectedQuantities[ticket.id] || 0) + change));
      selectedQuantities[ticket.id] = nextQuantity;
      quantity.textContent = String(nextQuantity);
      minus.disabled = nextQuantity === 0;
      plus.disabled = nextQuantity === ticket.maxQuantity;
      renderSelection();
    };
    minus.addEventListener('click', () => updateQuantity(-1));
    plus.addEventListener('click', () => updateQuantity(1));
    updateQuantity(0);
    controls.append(minus, quantity, plus);
    card.append(heading, description, prices, controls);
    ticketOptions.append(card);
  });
}

function openEvent(eventId) {
  const eventData = window.EVENT_DATA.find(event => event.id === eventId);
  if (!eventData) return;
  currentEvent = eventData;
  selectedQuantities = {};
  if (detailPage.hidden) previousStoreScroll = window.scrollY;
  document.body.classList.add('detail-mode');
  document.querySelector('.topbar').hidden = true;
  document.querySelector('.store-banner').hidden = true;
  document.querySelector('.store').hidden = true;
  detailPage.hidden = false;

  document.querySelector('#detailBreadcrumb').textContent = eventData.title;
  document.querySelector('#detailTitle').textContent = eventData.title;
  document.querySelector('#detailSubtitle').textContent = eventData.subtitle;
  document.querySelector('#detailDescription').textContent = eventData.description;
  document.querySelector('#detailDate').textContent = eventData.date;
  document.querySelector('#detailEndDate').textContent = eventData.endDate;
  const venue = document.querySelector('#detailVenueLink');
  venue.textContent = `${eventData.venue}, ${eventData.address}`;
  venue.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(eventData.mapQuery)}`;
  detailPoster.className = `detail-poster poster ${eventData.posterClass}`;
  detailPoster.replaceChildren();
  const kicker = document.createElement('span');
  kicker.className = 'poster-kicker';
  kicker.textContent = eventData.posterKicker;
  detailPoster.append(kicker);
  createPosterText(detailPoster, eventData.posterTitle, 'strong');
  createPosterText(detailPoster, eventData.posterSubtitle, 'small');
  const footer = document.createElement('i');
  footer.textContent = eventData.posterFooter;
  detailPoster.append(footer);
  renderTicketOptions();
  window.scrollTo(0, 0);
}

document.querySelectorAll('.buy-ticket').forEach(button => {
  button.addEventListener('click', () => openEvent(button.dataset.eventId));
});

document.querySelector('#backToStore').addEventListener('click', () => {
  detailPage.hidden = true;
  document.querySelector('.topbar').hidden = false;
  document.querySelector('.store-banner').hidden = false;
  document.querySelector('.store').hidden = false;
  document.body.classList.remove('detail-mode');
  window.scrollTo(0, previousStoreScroll);
});

document.querySelector('#shareEvent').addEventListener('click', async () => {
  if (!currentEvent) return;
  const shareData = { title: currentEvent.title, text: currentEvent.description, url: window.location.href };
  if (navigator.share) {
    try { await navigator.share(shareData); } catch (error) { if (error.name !== 'AbortError') console.error(error); }
  } else if (navigator.clipboard) {
    try { await navigator.clipboard.writeText(window.location.href); } catch (error) { console.error(error); }
  }
});

function openAdjacentEvent(direction) {
  if (!currentEvent) return;
  const index = window.EVENT_DATA.findIndex(event => event.id === currentEvent.id);
  const nextIndex = (index + direction + window.EVENT_DATA.length) % window.EVENT_DATA.length;
  openEvent(window.EVENT_DATA[nextIndex].id);
}
document.querySelector('#relatedBack').addEventListener('click', () => openAdjacentEvent(-1));
document.querySelector('#relatedNext').addEventListener('click', () => openAdjacentEvent(1));

const aboutToggle = document.querySelector('#aboutToggle');
const extraCopy = document.querySelector('#extraCopy');
aboutToggle.addEventListener('click', () => {
  const expanded = aboutToggle.getAttribute('aria-expanded') === 'true';
  aboutToggle.setAttribute('aria-expanded', String(!expanded));
  extraCopy.hidden = expanded;
  aboutToggle.textContent = expanded ? 'See More' : 'See Less';
});

updateCards();
updateArrows();
