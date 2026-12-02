const conditionLabels = {
  new: 'Novo',
  excellent: 'Excelente',
  good: 'Bom',
  fair: 'Regular',
  poor: 'Ruim',
  damaged: 'Danificado'
};
const MAX_PHOTOS_PER_ITEM = 5;

const state = {
  categories: [],
  locations: [],
  list: null,
  page: 1,
  perPage: 24,
  selectedItem: null,
  searchTimer: null,
  newPhotos: [],
  removedImageIds: new Set(),
  galleryImages: [],
  galleryIndex: 0,
  galleryTitle: '',
  detailGalleryIndex: 0,
  toastTimer: null,
  cacheWarningShown: false,
  offline: !navigator.onLine,
  user: null,
  csrfToken: null,
  googleClientId: null,
  googleNonce: null,
  authMode: 'login'
};

const elements = {
  addItemButton: document.querySelector('#addItemButton'),
  addCategoryButton: document.querySelector('#addCategoryButton'),
  addLocationButton: document.querySelector('#addLocationButton'),
  categoryFilter: document.querySelector('#categoryFilter'),
  conditionFilter: document.querySelector('#conditionFilter'),
  connectionLabel: document.querySelector('#connectionLabel'),
  connectionStatus: document.querySelector('#connectionStatus'),
  currentUserLabel: document.querySelector('#currentUserLabel'),
  deleteItemButton: document.querySelector('#deleteItemButton'),
  detailContent: document.querySelector('#detailContent'),
  detailDialog: document.querySelector('#detailDialog'),
  detailTitle: document.querySelector('#detailTitle'),
  editItemButton: document.querySelector('#editItemButton'),
  editorDialog: document.querySelector('#editorDialog'),
  emptyAddButton: document.querySelector('#emptyAddButton'),
  emptyMessage: document.querySelector('#emptyMessage'),
  emptyState: document.querySelector('#emptyState'),
  emptyTitle: document.querySelector('#emptyTitle'),
  errorNotice: document.querySelector('#errorNotice'),
  authPanel: document.querySelector('#authPanel'),
  authForm: document.querySelector('#authForm'),
  authTitle: document.querySelector('#authTitle'),
  authDescription: document.querySelector('#authDescription'),
  authDisplayName: document.querySelector('#authDisplayName'),
  displayNameField: document.querySelector('#displayNameField'),
  authEmail: document.querySelector('#authEmail'),
  authPassword: document.querySelector('#authPassword'),
  authError: document.querySelector('#authError'),
  authSubmit: document.querySelector('#authSubmit'),
  authToggle: document.querySelector('#authToggle'),
  passwordHelp: document.querySelector('#passwordHelp'),
  googleAuth: document.querySelector('#googleAuth'),
  googleButton: document.querySelector('#googleButton'),
  appContent: document.querySelector('#appContent'),
  form: document.querySelector('#itemForm'),
  formError: document.querySelector('#formError'),
  grid: document.querySelector('#itemGrid'),
  gridViewButton: document.querySelector('#gridViewButton'),
  itemCategory: document.querySelector('#itemCategory'),
  itemCount: document.querySelector('#itemCount'),
  itemLocation: document.querySelector('#itemLocation'),
  listViewButton: document.querySelector('#listViewButton'),
  locationFilter: document.querySelector('#locationFilter'),
  logoutButton: document.querySelector('#logoutButton'),
  nextPageButton: document.querySelector('#nextPageButton'),
  offlineNotice: document.querySelector('#offlineNotice'),
  pageLabel: document.querySelector('#pageLabel'),
  pagination: document.querySelector('#pagination'),
  photoInput: document.querySelector('#photoInput'),
  photoPreview: document.querySelector('#photoPreview'),
  photoCount: document.querySelector('#photoCount'),
  photoGalleryDialog: document.querySelector('#photoGalleryDialog'),
  galleryTitle: document.querySelector('#galleryTitle'),
  galleryCount: document.querySelector('#galleryCount'),
  galleryImage: document.querySelector('#galleryImage'),
  galleryStage: document.querySelector('#galleryStage'),
  galleryThumbnails: document.querySelector('#galleryThumbnails'),
  galleryPreviousButton: document.querySelector('#galleryPreviousButton'),
  galleryNextButton: document.querySelector('#galleryNextButton'),
  galleryCloseButton: document.querySelector('#galleryCloseButton'),
  previousPageButton: document.querySelector('#previousPageButton'),
  saveItemButton: document.querySelector('#saveItemButton'),
  searchInput: document.querySelector('#searchInput'),
  totalValue: document.querySelector('#totalValue'),
  toast: document.querySelector('#toast')
};

const cachePromise = new Promise((resolve, reject) => {
  if (!('indexedDB' in window)) {
    reject(new Error('Este navegador não oferece armazenamento offline.'));
    return;
  }

  const request = indexedDB.open('colecao-pwa', 1);
  request.onupgradeneeded = () => {
    if (!request.result.objectStoreNames.contains('snapshots')) {
      request.result.createObjectStore('snapshots');
    }
  };
  request.onsuccess = () => resolve(request.result);
  request.onerror = () => reject(request.error);
});

async function cacheGet(key) {
  const database = await cachePromise;
  return new Promise((resolve, reject) => {
    const request = database.transaction('snapshots').objectStore('snapshots').get(key);
    request.onsuccess = () => resolve(request.result ?? null);
    request.onerror = () => reject(request.error);
  });
}

async function cacheSet(key, value) {
  const database = await cachePromise;
  return new Promise((resolve, reject) => {
    const transaction = database.transaction('snapshots', 'readwrite');
    transaction.objectStore('snapshots').put(value, key);
    transaction.oncomplete = () => resolve();
    transaction.onerror = () => reject(transaction.error);
    transaction.onabort = () => reject(transaction.error);
  });
}

async function cacheDelete(key) {
  const database = await cachePromise;
  return new Promise((resolve, reject) => {
    const transaction = database.transaction('snapshots', 'readwrite');
    transaction.objectStore('snapshots').delete(key);
    transaction.oncomplete = () => resolve();
    transaction.onerror = () => reject(transaction.error);
    transaction.onabort = () => reject(transaction.error);
  });
}

async function clearLegacyCache() {
  try {
    await Promise.all(['items', 'categories', 'locations'].map(cacheDelete));
  } catch (error) {
    console.error('Não foi possível remover o cache anterior à autenticação.', error);
  }
}

async function storeOfflineSnapshot(key, value) {
  try {
    await cacheSet(key, value);
  } catch (error) {
    console.error('Não foi possível guardar dados para uso offline.', error);
    if (!state.cacheWarningShown) {
      state.cacheWarningShown = true;
      showToast('Não foi possível salvar uma cópia offline neste dispositivo.');
    }
  }
}

async function api(path, options = {}) {
  const headers = new Headers(options.headers || {});
  if (options.body !== undefined && !(options.body instanceof FormData)) {
    headers.set('Content-Type', 'application/json');
  }
  if (!['GET', 'HEAD'].includes((options.method || 'GET').toUpperCase()) && state.csrfToken) {
    headers.set('X-CSRF-Token', state.csrfToken);
  }

  const response = await fetch(path, { ...options, headers, credentials: 'same-origin' });
  const body = response.status === 204 ? null : await response.json();

  if (!response.ok) {
    const error = new Error(body?.error?.message || `A solicitação falhou (${response.status}).`);
    error.status = response.status;
    error.code = body?.error?.code || 'request_failed';
    if (error.code === 'csrf_token_invalid') {
      window.location.replace('/');
    }
    if (response.status === 401
      && (path === '/api/auth/me'
        || path === '/api/auth/logout'
        || path.startsWith('/api/items')
        || path.startsWith('/api/categories')
        || path.startsWith('/api/locations'))) {
      await handleUnauthorized();
    }
    throw error;
  }

  return body;
}

function cachedUser() {
  const serialized = localStorage.getItem('catalogo-auth-user');
  if (!serialized) {
    return null;
  }

  try {
    const user = JSON.parse(serialized);
    if (Number.isSafeInteger(user?.id) && user.id > 0
      && typeof user.display_name === 'string'
      && typeof user.email === 'string') {
      return user;
    }
  } catch (error) {
    console.warn('O usuário salvo para acesso offline está inválido.', error);
  }

  localStorage.removeItem('catalogo-auth-user');
  return null;
}

function userCacheKey(name, userId = state.user?.id) {
  if (!Number.isSafeInteger(userId) || userId < 1) {
    throw new Error('Não há uma conta selecionada para o cache offline.');
  }
  return `user-${userId}-${name}`;
}

function clearCollectionView() {
  state.list = null;
  state.categories = [];
  state.locations = [];
  state.selectedItem = null;
  state.page = 1;
  elements.grid.replaceChildren();
  elements.detailContent.replaceChildren();
  elements.searchInput.value = '';
  elements.categoryFilter.replaceChildren(new Option('Todas', ''));
  elements.locationFilter.replaceChildren(new Option('Todos', ''));
  elements.itemCategory.replaceChildren(new Option('Selecione', ''));
  elements.itemLocation.replaceChildren(new Option('Sem local definido', ''));
  elements.emptyState.hidden = true;
  elements.pagination.hidden = true;
  elements.offlineNotice.hidden = true;
  elements.errorNotice.hidden = true;
  if (elements.detailDialog.open) {
    elements.detailDialog.close();
  }
  if (elements.editorDialog.open) {
    elements.editorDialog.close();
  }
}

async function clearUserCache(userId) {
  await Promise.all(['items', 'categories', 'locations'].map((name) =>
    cacheDelete(userCacheKey(name, userId))
  )).catch((error) => {
    console.error('Não foi possível remover os dados offline da conta.', error);
  });
}

function showAuthPanel(message = '') {
  clearCollectionView();
  elements.appContent.hidden = true;
  elements.authPanel.hidden = false;
  elements.addItemButton.hidden = true;
  elements.logoutButton.hidden = true;
  elements.currentUserLabel.hidden = true;
  elements.authError.textContent = message;
  elements.authError.hidden = !message;
}

function showAppContent() {
  elements.authPanel.hidden = true;
  elements.appContent.hidden = false;
  elements.addItemButton.hidden = false;
  elements.logoutButton.hidden = false;
  elements.currentUserLabel.textContent = state.user?.display_name || '';
  elements.currentUserLabel.hidden = false;
}

async function setCurrentUser(user) {
  const previousUser = cachedUser();
  if (previousUser && previousUser.id !== Number(user.id)) {
    await clearUserCache(previousUser.id);
    clearCollectionView();
  }
  state.user = {
    ...user,
    id: Number(user.id)
  };
  localStorage.setItem('catalogo-auth-user', JSON.stringify(state.user));
  showAppContent();
}

async function handleUnauthorized() {
  const sessionWasAuthenticated = state.user !== null;
  const previousUser = state.user || cachedUser();
  if (previousUser) {
    await clearUserCache(Number(previousUser.id));
  }
  state.user = null;
  localStorage.removeItem('catalogo-auth-user');
  showAuthPanel('Sua sessão terminou. Entre novamente para acessar sua coleção.');
  if (sessionWasAuthenticated) {
    window.location.replace('/');
  }
}

function isNetworkError(error) {
  return !navigator.onLine || error instanceof TypeError;
}

function currentFilters() {
  return {
    q: elements.searchInput.value.trim(),
    category_id: elements.categoryFilter.value,
    condition_status: elements.conditionFilter.value,
    location_id: elements.locationFilter.value
  };
}

function queryString(filters, page = state.page) {
  const params = new URLSearchParams({ page: String(page), per_page: String(state.perPage) });
  Object.entries(filters).forEach(([key, value]) => {
    if (value) {
      params.set(key, value);
    }
  });
  return params.toString();
}

async function loadReference(endpoint, cacheKey) {
  const key = userCacheKey(cacheKey);
  try {
    const result = await api(endpoint);
    await storeOfflineSnapshot(key, result.data);
    return result.data;
  } catch (error) {
    if (!isNetworkError(error)) {
      throw error;
    }

    const cached = await cacheGet(key);
    if (cached) {
      state.offline = true;
      return cached;
    }
    throw error;
  }
}

async function loadReferences() {
  const [categories, locations] = await Promise.all([
    loadReference('/api/categories', 'categories'),
    loadReference('/api/locations', 'locations')
  ]);
  state.categories = categories;
  state.locations = locations;
  fillSelect(elements.categoryFilter, categories, 'Todas');
  fillSelect(elements.locationFilter, locations, 'Todos');
  fillSelect(elements.itemCategory, categories, 'Selecione');
  fillSelect(elements.itemLocation, locations, 'Sem local definido');
}

function fillSelect(select, options, firstLabel) {
  const previous = select.value;
  select.replaceChildren(new Option(firstLabel, ''));

  options.forEach((option) => {
    select.add(new Option(option.name, String(option.id)));
  });

  if (options.some((option) => String(option.id) === previous)) {
    select.value = previous;
  }
}

async function loadItems() {
  elements.errorNotice.hidden = true;
  try {
    const result = await api(`/api/items?${queryString(currentFilters())}`);
    state.list = result;
    state.offline = false;
    await storeOfflineSnapshot(userCacheKey('items'), result);
  } catch (error) {
    if (!isNetworkError(error)) {
      throw error;
    }

    const cached = await cacheGet(userCacheKey('items'));
    if (!cached) {
      throw new Error('Sem conexão e sem itens salvos neste dispositivo.');
    }
    state.offline = true;
    state.list = filterCachedItems(cached, currentFilters());
  }

  updateConnectionStatus();
  renderItems();
}

function filterCachedItems(cached, filters) {
  const query = filters.q.toLocaleLowerCase('pt-BR');
  const filtered = cached.items.filter((item) => {
    const matchesQuery = !query || [
      item.title,
      item.sku,
      item.subtitle_or_brand,
      item.notes,
      item.location_name
    ].some((value) => String(value || '').toLocaleLowerCase('pt-BR').includes(query));
    const matchesCategory = !filters.category_id || String(item.category_id) === filters.category_id;
    const matchesCondition = !filters.condition_status || item.condition_status === filters.condition_status;
    const matchesLocation = !filters.location_id || String(item.location_id) === filters.location_id;

    return matchesQuery && matchesCategory && matchesCondition && matchesLocation;
  });
  const offset = (state.page - 1) * state.perPage;
  const totalValue = filtered.reduce((sum, item) => sum + Number(item.purchase_price || 0), 0);

  return {
    items: filtered.slice(offset, offset + state.perPage),
    pagination: {
      page: state.page,
      per_page: state.perPage,
      total: filtered.length,
      pages: Math.ceil(filtered.length / state.perPage)
    },
    summary: {
      count: filtered.length,
      total_value: totalValue.toFixed(2)
    },
    offlineSourceTotal: cached.items.length
  };
}

function formatCurrency(value) {
  return new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL'
  }).format(Number(value || 0));
}

function text(value, fallback = '—') {
  const normalized = String(value ?? '').trim();
  return normalized || fallback;
}

function conditionTone(condition) {
  if (condition === 'poor' || condition === 'damaged') {
    return 'is-danger';
  }
  if (condition === 'fair') {
    return 'is-warning';
  }
  return '';
}

function safeImagePath(path) {
  if (!path) {
    return '';
  }
  try {
    const url = new URL(path, window.location.origin);
    return url.origin === window.location.origin ? url.href : '';
  } catch {
    return '';
  }
}

function createPlaceholder() {
  const placeholder = document.createElement('span');
  placeholder.className = 'item-image-placeholder';
  placeholder.setAttribute('aria-hidden', 'true');
  placeholder.innerHTML = '<svg viewBox="0 0 24 24"><path d="M4 7.5h16v12H4zM8 7.5l1.5-3h5l1.5 3"></path><circle cx="12" cy="13.5" r="3"></circle></svg>';
  return placeholder;
}

function createItemCard(item) {
  const card = document.createElement('article');
  card.className = 'item-card';
  const trigger = document.createElement('button');
  trigger.className = 'item-card-trigger';
  trigger.type = 'button';
  trigger.setAttribute('aria-label', `Ver detalhes de ${item.title}`);
  trigger.addEventListener('click', () => openDetails(item));

  const imageContainer = document.createElement('span');
  imageContainer.className = 'item-image';
  const images = Array.isArray(item.images) ? item.images : [];
  const imagePath = safeImagePath(images[0]?.image_path);
  if (imagePath) {
    const image = document.createElement('img');
    image.src = imagePath;
    image.alt = '';
    image.loading = 'lazy';
    image.onerror = () => {
      image.replaceWith(createPlaceholder());
    };
    imageContainer.append(image);
  } else {
    imageContainer.append(createPlaceholder());
  }
  if (images.length > 1) {
    const imageCount = document.createElement('span');
    imageCount.className = 'item-image-count';
    imageCount.textContent = `${images.length} fotos`;
    imageContainer.append(imageCount);
  }

  const content = document.createElement('span');
  content.className = 'item-card-content';

  const titleRow = document.createElement('span');
  titleRow.className = 'item-card-title-row';
  const title = document.createElement('span');
  title.className = 'item-card-title';
  title.textContent = text(item.title);
  const badge = document.createElement('span');
  badge.className = `condition-badge ${conditionTone(item.condition_status)}`;
  badge.textContent = conditionLabels[item.condition_status] || 'Sem condição';
  titleRow.append(title, badge);
  content.append(titleRow);

  if (item.subtitle_or_brand) {
    const subtitle = document.createElement('span');
    subtitle.className = 'item-card-subtitle';
    subtitle.textContent = item.subtitle_or_brand;
    content.append(subtitle);
  }

  const meta = document.createElement('span');
  meta.className = 'item-card-meta';
  meta.textContent = [item.category_name, item.location_name].filter(Boolean).join(' · ') || 'Sem categoria ou local';
  content.append(meta);

  if (item.purchase_price !== null && item.purchase_price !== '') {
    const value = document.createElement('span');
    value.className = 'item-card-value';
    value.textContent = formatCurrency(item.purchase_price);
    content.append(value);
  }

  trigger.append(imageContainer, content);
  card.append(trigger);
  return card;
}

function renderItems() {
  const result = state.list;
  if (!result) {
    return;
  }

  elements.grid.replaceChildren(...result.items.map(createItemCard));
  elements.itemCount.textContent = `${result.summary.count} ${result.summary.count === 1 ? 'item' : 'itens'}`;
  elements.totalValue.textContent = `Total: ${formatCurrency(result.summary.total_value)}`;

  const hasItems = result.items.length > 0;
  elements.grid.hidden = !hasItems;
  elements.emptyState.hidden = hasItems;
  elements.errorNotice.hidden = true;
  elements.offlineNotice.hidden = !state.offline;
  if (!hasItems) {
    const hasFilters = Object.values(currentFilters()).some(Boolean);
    elements.emptyTitle.textContent = hasFilters ? 'Nenhum item encontrado' : 'Sua coleção começa aqui';
    elements.emptyMessage.textContent = hasFilters
      ? 'Tente ajustar a busca ou os filtros para ver outros itens.'
      : 'Cadastre seu primeiro item para encontrá-lo rapidamente depois.';
    elements.emptyAddButton.hidden = hasFilters || state.offline;
  }

  const pages = result.pagination.pages;
  elements.pagination.hidden = pages <= 1;
  elements.pageLabel.textContent = `Página ${result.pagination.page} de ${pages}`;
  elements.previousPageButton.disabled = result.pagination.page <= 1 || state.offline;
  elements.nextPageButton.disabled = result.pagination.page >= pages || state.offline;

  if (state.offline && result.offlineSourceTotal > result.items.length) {
    elements.offlineNotice.lastElementChild.textContent =
      `Exibindo itens salvos neste dispositivo (${result.items.length} de ${result.offlineSourceTotal} disponíveis). Alterações precisam de conexão.`;
  } else if (state.offline) {
    elements.offlineNotice.lastElementChild.textContent =
      'Exibindo os últimos itens salvos neste dispositivo. Alterações precisam de conexão.';
  }
}

function updateConnectionStatus() {
  const offline = state.offline || !navigator.onLine;
  elements.connectionStatus.classList.toggle('is-offline', offline);
  elements.connectionLabel.textContent = offline ? 'Offline' : 'Online';
  elements.offlineNotice.hidden = !offline;
  elements.addItemButton.disabled = offline;
  elements.emptyAddButton.disabled = offline;
  elements.saveItemButton.disabled = offline;
  elements.addCategoryButton.disabled = offline;
  elements.addLocationButton.disabled = offline;
  elements.logoutButton.disabled = offline;
  elements.authSubmit.disabled = offline;
  elements.photoInput.disabled = offline || activePhotoCount() >= MAX_PHOTOS_PER_ITEM;
  if (offline) {
    elements.offlineNotice.hidden = false;
  }
}

function setView(view) {
  const isList = view === 'list';
  elements.grid.classList.toggle('is-list', isList);
  elements.gridViewButton.classList.toggle('is-selected', !isList);
  elements.listViewButton.classList.toggle('is-selected', isList);
  elements.gridViewButton.setAttribute('aria-pressed', String(!isList));
  elements.listViewButton.setAttribute('aria-pressed', String(isList));
  localStorage.setItem('collection-view', view);
}

function showError(message) {
  elements.errorNotice.textContent = message;
  elements.errorNotice.hidden = false;
}

function showToast(message) {
  window.clearTimeout(state.toastTimer);
  elements.toast.textContent = message;
  elements.toast.classList.add('is-visible');
  state.toastTimer = window.setTimeout(() => {
    elements.toast.classList.remove('is-visible');
  }, 3600);
}

function updateItemsSoon(resetPage = true) {
  window.clearTimeout(state.searchTimer);
  if (resetPage) {
    state.page = 1;
  }
  state.searchTimer = window.setTimeout(() => {
    loadItems().catch((error) => showError(error.message));
  }, 210);
}

function resetForm() {
  elements.form.reset();
  elements.form.elements.condition_status.value = 'good';
  elements.formError.hidden = true;
  elements.photoPreview.hidden = true;
  clearNewPhotos();
  state.removedImageIds.clear();
  elements.photoPreview.replaceChildren();
  elements.photoCount.textContent = '';
}

function openEditor(item = null) {
  if (state.offline || !navigator.onLine) {
    showToast('Para cadastrar ou editar, conecte-se à internet.');
    return;
  }

  resetForm();
  state.selectedItem = item;
  renderPhotoEditor();
  document.querySelector('#editorTitle').textContent = item ? 'Editar item' : 'Novo item';
  elements.saveItemButton.textContent = item ? 'Salvar alterações' : 'Salvar item';
  elements.form.elements.title.value = item?.title || '';
  elements.form.elements.category_id.value = item?.category_id || '';
  elements.form.elements.location_id.value = item?.location_id || '';
  elements.form.elements.condition_status.value = item?.condition_status || 'good';
  elements.form.elements.purchase_price.value = item?.purchase_price || '';
  elements.form.elements.purchase_date.value = item?.purchase_date || '';
  elements.form.elements.sku.value = item?.sku || '';
  elements.form.elements.subtitle_or_brand.value = item?.subtitle_or_brand || '';
  elements.form.elements.notes.value = item?.notes || '';
  elements.editorDialog.showModal();
  elements.form.elements.title.focus();
}

function addDetailField(container, label, value, wide = false) {
  const wrapper = document.createElement('div');
  wrapper.className = `detail-field${wide ? ' detail-field-wide' : ''}`;
  const heading = document.createElement('dt');
  heading.textContent = label;
  const content = document.createElement('dd');
  content.textContent = text(value);
  wrapper.append(heading, content);
  container.append(wrapper);
}

function renderDetailGallery(item) {
  const images = Array.isArray(item.images) ? item.images : [];
  if (images.length === 0) {
    return null;
  }

  const gallery = document.createElement('section');
  gallery.className = 'detail-gallery';
  gallery.setAttribute('aria-label', 'Fotos do item');
  const stage = document.createElement('div');
  stage.className = 'detail-gallery-stage';
  const previous = document.createElement('button');
  previous.className = 'detail-gallery-control';
  previous.type = 'button';
  previous.setAttribute('aria-label', 'Foto anterior');
  previous.textContent = '‹';
  const main = document.createElement('button');
  main.className = 'detail-gallery-main';
  main.type = 'button';
  main.setAttribute('aria-label', `Abrir galeria de ${images.length} fotos`);
  const image = document.createElement('img');
  image.alt = `Foto de ${item.title}`;
  const count = document.createElement('span');
  count.className = 'detail-gallery-count';
  main.append(image, count);
  const next = document.createElement('button');
  next.className = 'detail-gallery-control';
  next.type = 'button';
  next.setAttribute('aria-label', 'Próxima foto');
  next.textContent = '›';
  stage.append(previous, main, next);

  const thumbnails = document.createElement('div');
  thumbnails.className = 'detail-gallery-strip';
  thumbnails.setAttribute('role', 'group');
  thumbnails.setAttribute('aria-label', 'Selecionar foto');
  const thumbnailButtons = images.map((photo, index) => {
    const button = document.createElement('button');
    button.className = 'detail-gallery-thumb';
    button.type = 'button';
    button.setAttribute('aria-label', `Mostrar foto ${index + 1} de ${images.length}`);
    button.setAttribute('aria-pressed', 'false');
    const thumbnail = document.createElement('img');
    thumbnail.src = safeImagePath(photo.image_path);
    thumbnail.alt = '';
    button.append(thumbnail);
    button.addEventListener('click', () => {
      state.detailGalleryIndex = index;
      render();
    });
    thumbnails.append(button);
    return button;
  });

  function render() {
    const photo = images[state.detailGalleryIndex];
    image.src = safeImagePath(photo.image_full_path || photo.image_path);
    count.textContent = `${state.detailGalleryIndex + 1} de ${images.length} · ampliar`;
    previous.disabled = images.length < 2;
    next.disabled = images.length < 2;
    thumbnailButtons.forEach((button, index) => {
      button.setAttribute('aria-pressed', String(index === state.detailGalleryIndex));
    });
  }

  previous.addEventListener('click', () => {
    state.detailGalleryIndex = (state.detailGalleryIndex - 1 + images.length) % images.length;
    render();
  });
  next.addEventListener('click', () => {
    state.detailGalleryIndex = (state.detailGalleryIndex + 1) % images.length;
    render();
  });
  main.addEventListener('click', () => {
    openPhotoGallery(images, state.detailGalleryIndex, item.title);
  });
  render();
  gallery.append(stage, thumbnails);

  return gallery;
}

function openPhotoGallery(images, index, title) {
  if (!Array.isArray(images) || images.length === 0) {
    return;
  }
  state.galleryImages = images;
  state.galleryIndex = Math.max(0, Math.min(index, images.length - 1));
  state.galleryTitle = title;
  renderPhotoGallery();
  elements.photoGalleryDialog.showModal();
}

function renderPhotoGallery() {
  const photo = state.galleryImages[state.galleryIndex];
  if (!photo) {
    return;
  }

  elements.galleryTitle.textContent = state.galleryTitle;
  elements.galleryCount.textContent = `${state.galleryIndex + 1} de ${state.galleryImages.length}`;
  elements.galleryImage.src = safeImagePath(photo.image_full_path || photo.image_path);
  elements.galleryImage.alt = `Foto ${state.galleryIndex + 1} de ${state.galleryTitle}`;
  elements.galleryPreviousButton.disabled = state.galleryImages.length < 2;
  elements.galleryNextButton.disabled = state.galleryImages.length < 2;
  elements.galleryThumbnails.replaceChildren();

  state.galleryImages.forEach((image, index) => {
    const button = document.createElement('button');
    button.className = 'gallery-thumbnail';
    button.type = 'button';
    button.setAttribute('aria-label', `Mostrar foto ${index + 1} de ${state.galleryImages.length}`);
    button.setAttribute('aria-pressed', String(index === state.galleryIndex));
    const thumbnail = document.createElement('img');
    thumbnail.src = safeImagePath(image.image_path);
    thumbnail.alt = '';
    button.append(thumbnail);
    button.addEventListener('click', () => {
      state.galleryIndex = index;
      renderPhotoGallery();
    });
    elements.galleryThumbnails.append(button);
  });
}

function moveGallery(delta) {
  if (state.galleryImages.length < 2) {
    return;
  }
  state.galleryIndex = (state.galleryIndex + delta + state.galleryImages.length)
    % state.galleryImages.length;
  renderPhotoGallery();
}

function openDetails(item) {
  state.selectedItem = item;
  state.detailGalleryIndex = 0;
  elements.detailTitle.textContent = item.title;
  elements.detailContent.replaceChildren();

  const gallery = renderDetailGallery(item);
  if (gallery) {
    elements.detailContent.append(gallery);
  }

  const fields = document.createElement('dl');
  fields.className = 'detail-grid';
  addDetailField(fields, 'Categoria', item.category_name);
  addDetailField(fields, 'Local', item.location_name);
  addDetailField(fields, 'Condição', conditionLabels[item.condition_status] || item.condition_status);
  addDetailField(fields, 'Código / SKU', item.sku);
  addDetailField(fields, 'Marca ou série', item.subtitle_or_brand);
  addDetailField(fields, 'Valor pago', item.purchase_price === null ? null : formatCurrency(item.purchase_price));
  addDetailField(fields, 'Data de aquisição', item.purchase_date);
  addDetailField(fields, 'Observações', item.notes, true);
  elements.detailContent.append(fields);
  elements.deleteItemButton.disabled = state.offline || !navigator.onLine;
  elements.editItemButton.disabled = state.offline || !navigator.onLine;
  elements.detailDialog.showModal();
}

function formPayload() {
  const formData = new FormData(elements.form);
  return {
    title: String(formData.get('title') || '').trim(),
    category_id: Number(formData.get('category_id')),
    location_id: formData.get('location_id') ? Number(formData.get('location_id')) : null,
    condition_status: formData.get('condition_status'),
    purchase_price: formData.get('purchase_price') || null,
    purchase_date: formData.get('purchase_date') || null,
    sku: String(formData.get('sku') || '').trim() || null,
    subtitle_or_brand: String(formData.get('subtitle_or_brand') || '').trim() || null,
    notes: String(formData.get('notes') || '').trim() || null
  };
}

async function saveItem(event) {
  event.preventDefault();
  elements.formError.hidden = true;
  if (!elements.form.reportValidity()) {
    return;
  }

  const item = state.selectedItem;
  const photosToUpload = state.newPhotos.slice();
  const imagesToDelete = [...state.removedImageIds];
  const photosChanged = photosToUpload.length > 0 || imagesToDelete.length > 0;
  elements.saveItemButton.disabled = true;

  try {
    const result = await api(item ? `/api/items/${item.id}` : '/api/items', {
      method: item ? 'PATCH' : 'POST',
      body: JSON.stringify(formPayload())
    });
    state.selectedItem = result.data;
    if (!item) {
      document.querySelector('#editorTitle').textContent = 'Editar item';
      elements.saveItemButton.textContent = 'Salvar alterações';
    }

    try {
      for (const imageId of imagesToDelete) {
        const deletion = await api(`/api/items/${result.data.id}/images/${imageId}`, {
          method: 'DELETE'
        });
        state.selectedItem = deletion.data;
        state.removedImageIds.delete(imageId);
        renderPhotoEditor();
      }

      if (photosToUpload.length > 0) {
        const upload = new FormData();
        for (const photo of photosToUpload) {
          upload.append('images[]', photo.file, photo.file.name);
        }
        const imageResult = await api(`/api/items/${result.data.id}/images`, {
          method: 'POST',
          body: upload
        });
        state.selectedItem = imageResult.data;
        clearNewPhotos();
        renderPhotoEditor();
      }
    } catch (error) {
      elements.formError.textContent = `Os dados do item foram salvos, mas as fotos não foram atualizadas: ${error.message} Tente salvar novamente para repetir as operações pendentes.`;
      elements.formError.hidden = false;
      return;
    }

    elements.editorDialog.close();
    resetForm();
    state.selectedItem = null;
    await loadItems();
    showToast(photosChanged
      ? 'Item e fotos salvos com sucesso.'
      : 'Item salvo com sucesso.');
  } catch (error) {
    elements.formError.textContent = error.message;
    elements.formError.hidden = false;
  } finally {
    elements.saveItemButton.disabled = state.offline || !navigator.onLine;
  }
}

async function deleteSelectedItem() {
  const item = state.selectedItem;
  if (!item || state.offline || !navigator.onLine) {
    return;
  }
  if (!window.confirm(`Excluir “${item.title}” da coleção?`)) {
    return;
  }

  elements.deleteItemButton.disabled = true;
  try {
    await api(`/api/items/${item.id}`, { method: 'DELETE' });
    elements.detailDialog.close();
    await loadItems();
    showToast('Item removido.');
  } catch (error) {
    showToast(error.message);
  } finally {
    elements.deleteItemButton.disabled = state.offline || !navigator.onLine;
  }
}

async function createReference(kind) {
  if (state.offline || !navigator.onLine) {
    showToast('Para adicionar opções, conecte-se à internet.');
    return;
  }

  const isCategory = kind === 'categories';
  const label = isCategory ? 'categoria' : 'local';
  const name = window.prompt(`Nome da ${label}:`)?.trim();
  if (!name) {
    return;
  }

  const description = isCategory
    ? null
    : window.prompt('Descrição do local (opcional):')?.trim() || null;

  try {
    const result = await api(`/api/${kind}`, {
      method: 'POST',
      body: JSON.stringify(isCategory ? { name } : { name, description })
    });
    const option = result.data;
    if (isCategory) {
      state.categories = [...state.categories, option]
        .sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'));
      fillSelect(elements.categoryFilter, state.categories, 'Todas');
      fillSelect(elements.itemCategory, state.categories, 'Selecione');
      elements.itemCategory.value = String(option.id);
      await storeOfflineSnapshot(userCacheKey('categories'), state.categories);
    } else {
      state.locations = [...state.locations, option]
        .sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'));
      fillSelect(elements.locationFilter, state.locations, 'Todos');
      fillSelect(elements.itemLocation, state.locations, 'Sem local definido');
      elements.itemLocation.value = String(option.id);
      await storeOfflineSnapshot(userCacheKey('locations'), state.locations);
    }
    showToast(`${isCategory ? 'Categoria' : 'Local'} adicionado.`);
  } catch (error) {
    showToast(error.message);
  }
}

function activePhotoCount() {
  const savedPhotos = state.selectedItem?.images || [];
  return savedPhotos.filter((photo) => !state.removedImageIds.has(Number(photo.id))).length
    + state.newPhotos.length;
}

function clearNewPhotos() {
  for (const photo of state.newPhotos) {
    URL.revokeObjectURL(photo.url);
  }
  state.newPhotos = [];
  elements.photoInput.value = '';
}

function appendPhotoTile(source, label, actionLabel, action) {
  const tile = document.createElement('div');
  tile.className = 'photo-tile';
  const image = document.createElement('img');
  image.src = source;
  image.alt = label;
  const photoLabel = document.createElement('span');
  photoLabel.className = 'photo-tile-label';
  photoLabel.textContent = label;
  const button = document.createElement('button');
  button.className = 'button button-quiet';
  button.type = 'button';
  button.textContent = actionLabel;
  button.addEventListener('click', action);
  tile.append(image, photoLabel, button);
  elements.photoPreview.append(tile);

  return tile;
}

function renderPhotoEditor() {
  const savedPhotos = state.selectedItem?.images || [];
  elements.photoPreview.replaceChildren();

  for (const photo of savedPhotos) {
    const imageId = Number(photo.id);
    const isRemoving = state.removedImageIds.has(imageId);
    const tile = appendPhotoTile(
      safeImagePath(photo.image_path),
      `Foto ${photo.position}`,
      isRemoving ? 'Desfazer' : 'Remover',
      () => {
        if (isRemoving) {
          if (activePhotoCount() >= MAX_PHOTOS_PER_ITEM) {
            showToast('Remova outra foto antes de restaurar esta.');
            return;
          }
          state.removedImageIds.delete(imageId);
        } else {
          state.removedImageIds.add(imageId);
        }
        renderPhotoEditor();
      }
    );
    if (isRemoving) {
      tile.classList.add('is-removing');
    }
  }

  state.newPhotos.forEach((photo, index) => {
    appendPhotoTile(photo.url, `Nova foto ${index + 1}`, 'Remover', () => {
      URL.revokeObjectURL(photo.url);
      state.newPhotos.splice(index, 1);
      renderPhotoEditor();
    });
  });

  const count = activePhotoCount();
  const available = MAX_PHOTOS_PER_ITEM - count;
  elements.photoCount.textContent = available > 0
    ? `${count} de ${MAX_PHOTOS_PER_ITEM} fotos. Você pode adicionar mais ${available}.`
    : `${count} de ${MAX_PHOTOS_PER_ITEM} fotos. Remova uma para adicionar outra.`;
  elements.photoInput.disabled = state.offline || !navigator.onLine || available <= 0;
  elements.photoPreview.hidden = elements.photoPreview.childElementCount === 0;
}

function handlePhotoSelection() {
  const selectedFiles = Array.from(elements.photoInput.files);
  elements.photoInput.value = '';
  let warning = '';

  for (const file of selectedFiles) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      warning = 'Use imagens JPEG, PNG ou WebP.';
      continue;
    }
    if (file.size > 8 * 1024 * 1024) {
      warning = 'Cada foto deve ter no máximo 8 MB.';
      continue;
    }
    if (activePhotoCount() >= MAX_PHOTOS_PER_ITEM) {
      warning = 'Cada item pode ter no máximo 5 fotos.';
      break;
    }
    state.newPhotos.push({ file, url: URL.createObjectURL(file) });
  }

  renderPhotoEditor();
  if (warning) {
    showToast(warning);
  }
}

function closeEditor() {
  elements.editorDialog.close();
  resetForm();
}

function setAuthMode(mode) {
  state.authMode = mode;
  const isRegister = mode === 'register';
  elements.authTitle.textContent = isRegister ? 'Crie sua conta' : 'Entre na sua conta';
  elements.authDescription.textContent = isRegister
    ? 'Sua coleção será privada e acessível somente pela sua conta.'
    : 'Acesse sua coleção privada de qualquer dispositivo.';
  elements.displayNameField.hidden = !isRegister;
  elements.authDisplayName.required = isRegister;
  elements.authPassword.autocomplete = isRegister ? 'new-password' : 'current-password';
  elements.passwordHelp.hidden = !isRegister;
  elements.authSubmit.textContent = isRegister ? 'Criar conta' : 'Entrar';
  elements.authToggle.textContent = isRegister ? 'Já tenho uma conta' : 'Criar uma conta';
  elements.authError.hidden = true;
}

async function completeAuthentication(result) {
  state.csrfToken = result.data.csrf_token;
  await setCurrentUser(result.data.user);
  state.offline = false;
  updateConnectionStatus();
  elements.errorNotice.hidden = true;
  try {
    await loadReferences();
    await loadItems();
  } catch (error) {
    if (error.status === 401) {
      return;
    }
    if (isNetworkError(error)) {
      state.offline = true;
      updateConnectionStatus();
      try {
        await loadReferences();
        await loadItems();
      } catch (offlineError) {
        showError(offlineError.message);
      }
      return;
    }
    showError(error.message);
  }
}

async function submitAuthentication(event) {
  event.preventDefault();
  elements.authError.hidden = true;
  if (!elements.authForm.reportValidity()) {
    return;
  }

  const isRegister = state.authMode === 'register';
  const payload = {
    email: elements.authEmail.value.trim(),
    password: elements.authPassword.value
  };
  if (isRegister) {
    payload.display_name = elements.authDisplayName.value.trim();
  }

  elements.authSubmit.disabled = true;
  try {
    const result = await api(`/api/auth/${isRegister ? 'register' : 'login'}`, {
      method: 'POST',
      body: JSON.stringify(payload)
    });
    await completeAuthentication(result);
    elements.authForm.reset();
    setAuthMode('login');
  } catch (error) {
    elements.authError.textContent = error.message;
    elements.authError.hidden = false;
  } finally {
    elements.authSubmit.disabled = !navigator.onLine;
  }
}

async function handleGoogleCredential(response) {
  if (!response?.credential) {
    elements.authError.textContent = 'O Google não retornou uma credencial válida.';
    elements.authError.hidden = false;
    return;
  }

  try {
    const result = await api('/api/auth/google', {
      method: 'POST',
      body: JSON.stringify({
        credential: response.credential,
        google_nonce: state.googleNonce
      })
    });
    await completeAuthentication(result);
  } catch (error) {
    elements.authError.textContent = error.message;
    elements.authError.hidden = false;
  }
}

function configureGoogleSignIn(clientId, nonce) {
  if (!clientId) {
    elements.googleAuth.hidden = true;
    return;
  }

  state.googleNonce = nonce;
  elements.googleAuth.hidden = false;
  const script = document.createElement('script');
  script.src = 'https://accounts.google.com/gsi/client';
  script.async = true;
  script.defer = true;
  script.onload = () => {
    if (!window.google?.accounts?.id) {
      showToast('Não foi possível carregar o login do Google.');
      return;
    }

    window.google.accounts.id.initialize({
      client_id: clientId,
      nonce,
      callback: handleGoogleCredential
    });
    window.google.accounts.id.renderButton(elements.googleButton, {
      theme: 'outline',
      size: 'large',
      text: 'continue_with',
      shape: 'rectangular',
      locale: 'pt-BR',
      width: 320
    });
  };
  script.onerror = () => showToast('Não foi possível carregar o login do Google.');
  document.head.append(script);
}

async function logout() {
  if (!state.user || !navigator.onLine) {
    return;
  }

  elements.logoutButton.disabled = true;
  try {
    await api('/api/auth/logout', { method: 'POST' });
    await clearUserCache(state.user.id);
    state.user = null;
    state.csrfToken = null;
    state.list = null;
    state.categories = [];
    state.locations = [];
    localStorage.removeItem('catalogo-auth-user');
    elements.grid.replaceChildren();
    elements.categoryFilter.replaceChildren(new Option('Todas', ''));
    elements.locationFilter.replaceChildren(new Option('Todos', ''));
    elements.itemCategory.replaceChildren(new Option('Selecione', ''));
    elements.itemLocation.replaceChildren(new Option('Sem local definido', ''));
    showAuthPanel();
    setAuthMode('login');
    window.location.replace('/');
  } catch (error) {
    showToast(error.message);
  } finally {
    elements.logoutButton.disabled = !navigator.onLine;
  }
}

async function initialize() {
  setView(localStorage.getItem('collection-view') === 'list' ? 'list' : 'grid');
  updateConnectionStatus();
  await clearLegacyCache();

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/service-worker.js').catch((error) => {
      console.error('Não foi possível registrar o service worker.', error);
    });
  }

  try {
    const csrf = await api('/api/auth/csrf');
    state.csrfToken = csrf.data.csrf_token;
    const authConfig = await api('/api/auth/config');
    state.googleClientId = authConfig.data.google_client_id;
    state.googleNonce = authConfig.data.google_nonce;
    configureGoogleSignIn(state.googleClientId, state.googleNonce);
    const session = await api('/api/auth/me');
    await setCurrentUser(session.data.user);
    state.offline = false;
    updateConnectionStatus();
    await loadReferences();
    await loadItems();
  } catch (error) {
    if (isNetworkError(error)) {
      const user = cachedUser();
      if (user) {
        state.user = user;
        showAppContent();
        state.offline = true;
        updateConnectionStatus();
        try {
          await loadReferences();
          await loadItems();
        } catch (offlineError) {
          showError(offlineError.message);
        }
        return;
      }
      state.offline = true;
      updateConnectionStatus();
      showAuthPanel('Conecte-se à internet para entrar ou criar sua conta.');
      return;
    }
    if (error.status === 401) {
      showAuthPanel();
      return;
    }
    if (state.user) {
      showAppContent();
      showError(error.message);
      return;
    }
    showAuthPanel(error.message);
  }
}

elements.authForm.addEventListener('submit', submitAuthentication);
elements.authToggle.addEventListener('click', () => {
  setAuthMode(state.authMode === 'login' ? 'register' : 'login');
});
elements.logoutButton.addEventListener('click', logout);
elements.addItemButton.addEventListener('click', () => openEditor());
elements.emptyAddButton.addEventListener('click', () => openEditor());
elements.addCategoryButton.addEventListener('click', () => createReference('categories'));
elements.addLocationButton.addEventListener('click', () => createReference('locations'));
elements.searchInput.addEventListener('input', () => updateItemsSoon());
elements.categoryFilter.addEventListener('change', () => updateItemsSoon());
elements.conditionFilter.addEventListener('change', () => updateItemsSoon());
elements.locationFilter.addEventListener('change', () => updateItemsSoon());
elements.gridViewButton.addEventListener('click', () => setView('grid'));
elements.listViewButton.addEventListener('click', () => setView('list'));
elements.form.addEventListener('submit', saveItem);
elements.deleteItemButton.addEventListener('click', deleteSelectedItem);
elements.editItemButton.addEventListener('click', () => {
  const item = state.selectedItem;
  elements.detailDialog.close();
  openEditor(item);
});
elements.photoInput.addEventListener('change', handlePhotoSelection);
elements.galleryCloseButton.addEventListener('click', () => elements.photoGalleryDialog.close());
elements.galleryPreviousButton.addEventListener('click', () => moveGallery(-1));
elements.galleryNextButton.addEventListener('click', () => moveGallery(1));
elements.photoGalleryDialog.addEventListener('keydown', (event) => {
  if (event.key === 'ArrowLeft') {
    event.preventDefault();
    moveGallery(-1);
  } else if (event.key === 'ArrowRight') {
    event.preventDefault();
    moveGallery(1);
  }
});
let galleryPointerStartX = null;
elements.galleryStage.addEventListener('pointerdown', (event) => {
  galleryPointerStartX = event.pointerType === 'touch' ? event.clientX : null;
});
elements.galleryStage.addEventListener('pointerup', (event) => {
  if (galleryPointerStartX === null) {
    return;
  }
  const distance = event.clientX - galleryPointerStartX;
  galleryPointerStartX = null;
  if (Math.abs(distance) > 48) {
    moveGallery(distance < 0 ? 1 : -1);
  }
});
elements.galleryStage.addEventListener('pointercancel', () => {
  galleryPointerStartX = null;
});
document.querySelectorAll('[data-close-editor]').forEach((button) => {
  button.addEventListener('click', closeEditor);
});
document.querySelectorAll('[data-close-detail]').forEach((button) => {
  button.addEventListener('click', () => elements.detailDialog.close());
});
elements.previousPageButton.addEventListener('click', () => {
  if (state.page > 1) {
    state.page -= 1;
    updateItemsSoon(false);
  }
});
elements.nextPageButton.addEventListener('click', () => {
  state.page += 1;
  updateItemsSoon(false);
});
elements.galleryImage.addEventListener('error', () => {
  showToast('Não foi possível abrir esta foto.');
});
window.addEventListener('online', () => {
  state.offline = false;
  updateConnectionStatus();
  if (!state.user) {
    initialize();
    return;
  }
  loadReferences().then(loadItems).catch((error) => showError(error.message));
});
window.addEventListener('offline', async () => {
  state.offline = true;
  state.page = 1;
  updateConnectionStatus();
  try {
    const cached = state.user ? await cacheGet(userCacheKey('items')) : null;
    if (cached) {
      state.list = filterCachedItems(cached, currentFilters());
      renderItems();
    }
  } catch (error) {
    showError(error.message);
  }
});
window.addEventListener('keydown', (event) => {
  if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
    event.preventDefault();
    elements.searchInput.focus();
  }
});

setAuthMode('login');
initialize();
