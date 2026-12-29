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

function renderSelection() {
  const summary = document.querySelector('#selectionSummary');
  const selected = currentEvent.tickets
    .map(ticket => ({ ...ticket, quantity: selectedQuantities[ticket.id] || 0 }))
    .filter(ticket => ticket.quantity > 0);
  const count = selected.reduce((total, ticket) => total + ticket.quantity, 0);
  const total = selected.reduce((sum, ticket) => sum + ticket.price * ticket.quantity, 0);
  summary.hidden = false;
  document.querySelector('#buySelectedTickets').disabled = count === 0 || checkoutLocked;
  document.querySelector('#selectionCount').textContent = `${count} ${count === 1 ? 'ticket' : 'tickets'} selected`;
  document.querySelector('#selectionBreakdown').textContent = selected.map(ticket => `${ticket.quantity} × ${ticket.name}`).join(' · ');
  document.querySelector('#selectionTotal').textContent = money(total);
  document.querySelector('#checkoutTotal').textContent = money(total);
}

const checkoutDialog = document.querySelector('#checkoutDialog');
const checkoutForm = document.querySelector('#checkoutForm');
const checkoutPhoneInput = checkoutForm.querySelector('input[name="phone"]');
function cleanKenyanPhoneDigits(raw) {
  let digits = String(raw || '').replace(/\D+/g, '');
  if (digits.startsWith('254') && digits.length > 9) digits = digits.slice(3);
  else if (digits.startsWith('0') && digits.length > 9) digits = digits.slice(1);
  return digits.slice(0, 9);
}
checkoutPhoneInput.addEventListener('paste', event => {
  const pasted = event.clipboardData?.getData('text') ?? '';
  if (!pasted) return;
  event.preventDefault();
  checkoutPhoneInput.value = cleanKenyanPhoneDigits(pasted);
});
checkoutPhoneInput.addEventListener('input', () => {
  const cleaned = cleanKenyanPhoneDigits(checkoutPhoneInput.value);
  if (checkoutPhoneInput.value !== cleaned) checkoutPhoneInput.value = cleaned;
});
let purchasePollTimer = null;
let activePurchaseReference = '';
let checkoutLocked = false;
let paymentToastTimer = null;
let lastPaymentToastKey = '';

function showPaymentToast(kind, message, key) {
  if (lastPaymentToastKey === key) return;
  lastPaymentToastKey = key;
  const toast = document.querySelector('#paymentToast');
  toast.classList.toggle('payment-toast-success', kind === 'success');
  toast.classList.toggle('payment-toast-failure', kind === 'failure');
  document.querySelector('#paymentToastIcon').textContent = kind === 'success' ? '✓' : '×';
  document.querySelector('#paymentToastText').textContent = message;
  toast.hidden = false;
  window.clearTimeout(paymentToastTimer);
  paymentToastTimer = window.setTimeout(() => { toast.hidden = true; }, 3000);
}

function setCheckoutLocked(locked) {
  checkoutLocked = locked;
  const count = Object.values(selectedQuantities).reduce((total, quantity) => total + Number(quantity || 0), 0);
  document.querySelector('#buySelectedTickets').disabled = locked || count === 0;
}

document.querySelector('#buySelectedTickets').addEventListener('click', () => {
  if (checkoutLocked) return;
  document.querySelector('#checkoutError').hidden = true;
  document.querySelector('#checkoutStatus').hidden = true;
  const submit = document.querySelector('#checkoutSubmit');
  submit.disabled = false;
  submit.textContent = 'Send M-Pesa prompt';
  checkoutForm.hidden = false;
  checkoutDialog.showModal();
});
document.querySelector('[data-close-checkout]').addEventListener('click', () => checkoutDialog.close());
checkoutDialog.addEventListener('click', event => { if (event.target === checkoutDialog) checkoutDialog.close(); });

function showPurchaseStatus(purchase) {
  if (purchase.reference) sessionStorage.removeItem('harkCheckoutRequestId');
  document.querySelector('#checkoutStatus').hidden = false;
  document.querySelector('#checkoutForm').hidden = true;
  const paymentComplete = purchase.status === 'paid' || purchase.status === 'paid_waiting_receipt';
  const emailComplete = purchase.emailStatus === 'sent';
  const failed = purchase.status === 'failed';
  const paymentStep = document.querySelector('#paymentStep');
  const emailStep = document.querySelector('#emailStep');
  paymentStep.classList.toggle('complete', paymentComplete);
  paymentStep.classList.toggle('failed', failed);
  emailStep.classList.toggle('complete', emailComplete);
  document.querySelector('#checkoutStepLine').classList.toggle('complete', paymentComplete);
  paymentStep.querySelector('.checkout-step-circle').textContent = paymentComplete ? '✓' : (failed ? '×' : '1');
  emailStep.querySelector('.checkout-step-circle').textContent = emailComplete ? '✓' : '2';
  paymentStep.querySelector('small').textContent = paymentComplete ? 'Payment confirmed' : (failed ? 'Payment not completed' : 'Waiting for confirmation');
  emailStep.querySelector('small').textContent = emailComplete ? 'Tickets sent' : (purchase.emailStatus === 'sending' ? 'Sending tickets' : (paymentComplete ? 'Queued to send' : 'Waiting to send'));
  const statusMessage = paymentComplete && emailComplete ? 'See you at the event!' : (purchase.message || 'Validating your M-Pesa payment.');
  document.querySelector('#checkoutStatusMessage').textContent = statusMessage;
  document.querySelector('.checkout-status-message').classList.toggle('checkout-status-failure', failed);
  document.querySelector('.checkout-status-message').classList.toggle('checkout-status-success', paymentComplete && emailComplete);
  document.querySelector('#checkoutStatus').dataset.status = purchase.status;
  setCheckoutLocked(purchase.status !== 'failed');
  const spinner = document.querySelector('.checkout-spinner');
  spinner.hidden = purchase.status === 'failed' || (purchase.status === 'paid' && purchase.emailStatus === 'sent');
  if (purchase.status === 'paid' && purchase.emailStatus === 'sent') {
    showPaymentToast('success', 'Payment successful. Ticket email sent. See you at the event!', `${purchase.reference}:success`);
    setCheckoutLocked(false);
    window.clearTimeout(purchasePollTimer);
    sessionStorage.removeItem('harkLastPurchaseReference');
    if (currentEvent) {
      selectedQuantities = {};
      renderTicketOptions();
    }
  } else if (purchase.status === 'failed') {
    showPaymentToast('failure', purchase.message || 'M-Pesa payment failed.', `${purchase.reference}:failed`);
    window.clearTimeout(purchasePollTimer);
    spinner.hidden = true;
    sessionStorage.removeItem('harkLastPurchaseReference');
  }
}

async function pollPurchase(reference) {
  if (!reference) return;
  activePurchaseReference = reference;
  try {
    const response = await fetch(`payments/status.php?reference=${encodeURIComponent(reference)}`, { cache: 'no-store' });
    const purchase = await response.json();
    if (response.ok) showPurchaseStatus(purchase);
    else document.querySelector('#checkoutStatusMessage').textContent = purchase.message || 'We are still validating your payment.';
  } catch {
    document.querySelector('#checkoutStatusMessage').textContent = 'Connection interrupted. Your payment status is saved; reconnecting to validate it…';
  }
  const latestStatus = document.querySelector('#checkoutStatus').dataset.status;
  const isDone = latestStatus === 'failed' || (latestStatus === 'paid' && document.querySelector('.checkout-spinner').hidden);
  if (!isDone) purchasePollTimer = window.setTimeout(() => pollPurchase(activePurchaseReference), 5000);
}

checkoutForm.addEventListener('submit', async event => {
  event.preventDefault();
  if (!currentEvent) return;
  const selectedTickets = Object.fromEntries(Object.entries(selectedQuantities).filter(([, quantity]) => quantity > 0));
  if (!Object.keys(selectedTickets).length) return;
  const submit = document.querySelector('#checkoutSubmit');
  const error = document.querySelector('#checkoutError');
  error.hidden = true;
  submit.disabled = true;
  submit.textContent = 'Contacting M-Pesa…';
  setCheckoutLocked(true);
  let requestId = sessionStorage.getItem('harkCheckoutRequestId');
  if (!requestId) {
    requestId = window.crypto?.randomUUID ? window.crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, character => {
      const random = Math.floor(Math.random() * 16);
      return (character === 'x' ? random : (random & 3) | 8).toString(16);
    });
    sessionStorage.setItem('harkCheckoutRequestId', requestId);
  }
  const formData = new FormData(checkoutForm);
  const localPhone = cleanKenyanPhoneDigits(formData.get('phone'));
  if (!/^[17]\d{8}$/.test(localPhone)) {
    error.textContent = 'Enter the last 9 digits of your M-Pesa number starting with 7 or 1 (e.g. 712345678).';
    error.hidden = false;
    setCheckoutLocked(false);
    submit.disabled = false;
    submit.textContent = 'Send M-Pesa prompt';
    return;
  }
  try {
    const response = await fetch('payments/initiate.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.PAYMENT_CSRF },
      body: JSON.stringify({
        event: currentEvent.id,
        tickets: selectedTickets,
        name: formData.get('name'),
        email: formData.get('email'),
        phone: `254${localPhone}`,
        requestId,
      }),
    });
    const purchase = await response.json();
    if (!response.ok) throw new Error(purchase.message || 'Checkout could not be started.');
    document.querySelector('#checkoutTotal').textContent = money(purchase.amount);
    sessionStorage.removeItem('harkCheckoutRequestId');
    sessionStorage.setItem('harkLastPurchaseReference', purchase.reference);
    checkoutForm.reset();
    showPurchaseStatus(purchase);
    if (!['paid', 'failed'].includes(purchase.status) || purchase.emailStatus !== 'sent') pollPurchase(purchase.reference);
  } catch (checkoutError) {
    error.textContent = checkoutError instanceof TypeError
      ? 'Connection interrupted. Refresh this page to recover your saved payment status before trying again.'
      : checkoutError.message;
    error.hidden = false;
    if (checkoutError instanceof TypeError) {
      checkoutForm.hidden = true;
      document.querySelector('#checkoutStatus').hidden = false;
      document.querySelector('.checkout-spinner').hidden = false;
      document.querySelector('#checkoutStatusMessage').textContent = 'Connection interrupted. Checking the saved M-Pesa request before allowing another payment…';
      pollSessionPurchase();
    } else {
      setCheckoutLocked(false);
      submit.disabled = false;
      submit.textContent = 'Send M-Pesa prompt';
    }
  }
});

async function pollSessionPurchase() {
  try {
    const response = await fetch('payments/status.php', { cache: 'no-store' });
    const purchase = await response.json();
    if (response.ok && purchase.reference) {
      sessionStorage.setItem('harkLastPurchaseReference', purchase.reference);
      showPurchaseStatus(purchase);
      if (purchase.status !== 'failed' && !(purchase.status === 'paid' && purchase.emailStatus === 'sent')) pollPurchase(purchase.reference);
      return;
    }
    if (response.status === 404) {
      setCheckoutLocked(false);
      checkoutForm.hidden = false;
      document.querySelector('#checkoutStatus').hidden = true;
      document.querySelector('#checkoutError').textContent = 'No payment request was saved. You can try again.';
      document.querySelector('#checkoutError').hidden = false;
      document.querySelector('#checkoutSubmit').disabled = false;
      document.querySelector('#checkoutSubmit').textContent = 'Send M-Pesa prompt';
      return;
    }
  } catch {
    document.querySelector('#checkoutStatusMessage').textContent = 'Still reconnecting. Your payment request remains locked against duplicate charges.';
  }
  purchasePollTimer = window.setTimeout(pollSessionPurchase, 5000);
}

async function restorePurchaseStatus() {
  const reference = sessionStorage.getItem('harkLastPurchaseReference');
  try {
    const url = reference ? `payments/status.php?reference=${encodeURIComponent(reference)}` : 'payments/status.php';
    const response = await fetch(url, { cache: 'no-store' });
    if (!response.ok) return;
    const purchase = await response.json();
    if (!purchase.reference) return;
    activePurchaseReference = purchase.reference;
    sessionStorage.setItem('harkLastPurchaseReference', purchase.reference);
    showPurchaseStatus(purchase);
    checkoutDialog.showModal();
    if (purchase.status !== 'failed' && !(purchase.status === 'paid' && purchase.emailStatus === 'sent')) pollPurchase(purchase.reference);
  } catch {
    // A later page visit can still recover the purchase from the server session.
  }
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
    const currentPrice = document.createElement('strong');
    currentPrice.textContent = money(ticket.price);
    if (Number(ticket.originalPrice) > Number(ticket.price)) {
      const oldPrice = document.createElement('s');
      oldPrice.textContent = money(ticket.originalPrice);
      prices.append(oldPrice);
    }
    prices.append(currentPrice);
    const availability = document.createElement('p');
    availability.className = `ticket-availability ticket-state-${ticket.availabilityStatus}`;
    const remaining = Number(ticket.remaining);
    const total = Number(ticket.quantityTotal);
    const showLowStock = total > 0 && remaining > 0 && remaining <= total * 0.1;
    availability.textContent = ticket.availabilityStatus === 'available' && showLowStock
      ? `${ticket.availabilityLabel} · Only ${remaining} tickets remaining`
      : ticket.availabilityLabel;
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
    const canSelect = ticket.availabilityStatus === 'available' && Number(ticket.remaining) > 0;
    const maxSelectable = canSelect ? Math.min(Number(ticket.maxQuantity), Number(ticket.remaining)) : 0;
    const updateQuantity = change => {
      const nextQuantity = Math.max(0, Math.min(maxSelectable, (selectedQuantities[ticket.id] || 0) + change));
      selectedQuantities[ticket.id] = nextQuantity;
      quantity.textContent = String(nextQuantity);
      minus.disabled = nextQuantity === 0;
      plus.disabled = !canSelect || nextQuantity === maxSelectable;
      renderSelection();
    };
    minus.addEventListener('click', () => updateQuantity(-1));
    plus.addEventListener('click', () => updateQuantity(1));
    updateQuantity(0);
    controls.append(minus, quantity, plus);
    card.append(heading, description, prices, availability, controls);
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
  document.querySelector('#detailMonth').textContent = eventData.dateMonth;
  document.querySelector('#detailDay').textContent = eventData.dateDay;
  const venue = document.querySelector('#detailVenueLink');
  document.querySelector('#detailLocation').textContent = eventData.location;
  venue.href = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(eventData.mapQuery)}`;
  detailPoster.className = 'detail-poster poster event-detail-poster';
  detailPoster.replaceChildren();
  if (eventData.thumbnail) {
    const thumbnail = document.createElement('img');
    thumbnail.src = eventData.thumbnail;
    thumbnail.alt = `${eventData.title} event thumbnail`;
    detailPoster.append(thumbnail);
  }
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
restorePurchaseStatus();
