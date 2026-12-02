const conditionLabels = {
  new: 'Novo',
  excellent: 'Excelente',
  good: 'Bom',
  fair: 'Regular',
  poor: 'Ruim',
  damaged: 'Danificado'
};

const state = {
  categories: [],
  locations: [],
  list: null,
  page: 1,
  perPage: 24,
  selectedItem: null,
  searchTimer: null,
  photoUrl: null,
  toastTimer: null,
  cacheWarningShown: false,
  offline: !navigator.onLine
};

const elements = {
  addItemButton: document.querySelector('#addItemButton'),
  addCategoryButton: document.querySelector('#addCategoryButton'),
  addLocationButton: document.querySelector('#addLocationButton'),
  categoryFilter: document.querySelector('#categoryFilter'),
  conditionFilter: document.querySelector('#conditionFilter'),
  connectionLabel: document.querySelector('#connectionLabel'),
  connectionStatus: document.querySelector('#connectionStatus'),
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
  form: document.querySelector('#itemForm'),
  formError: document.querySelector('#formError'),
  grid: document.querySelector('#itemGrid'),
  gridViewButton: document.querySelector('#gridViewButton'),
  itemCategory: document.querySelector('#itemCategory'),
  itemCount: document.querySelector('#itemCount'),
  itemLocation: document.querySelector('#itemLocation'),
  listViewButton: document.querySelector('#listViewButton'),
  locationFilter: document.querySelector('#locationFilter'),
  nextPageButton: document.querySelector('#nextPageButton'),
  offlineNotice: document.querySelector('#offlineNotice'),
  pageLabel: document.querySelector('#pageLabel'),
  pagination: document.querySelector('#pagination'),
  photoInput: document.querySelector('#photoInput'),
  photoPreview: document.querySelector('#photoPreview'),
  photoPreviewImage: document.querySelector('#photoPreviewImage'),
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
  if (options.body) {
    headers.set('Content-Type', 'application/json');
  }

  const response = await fetch(path, { ...options, headers });
  const body = response.status === 204 ? null : await response.json();

  if (!response.ok) {
    throw new Error(body?.error?.message || `A solicitação falhou (${response.status}).`);
  }

  return body;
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
  try {
    const result = await api(endpoint);
    await storeOfflineSnapshot(cacheKey, result.data);
    return result.data;
  } catch (error) {
    if (!isNetworkError(error)) {
      throw error;
    }

    const cached = await cacheGet(cacheKey);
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
    await storeOfflineSnapshot('items', result);
  } catch (error) {
    if (!isNetworkError(error)) {
      throw error;
    }

    const cached = await cacheGet('items');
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
  const imagePath = safeImagePath(item.image_path);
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
  elements.photoInput.value = '';
  elements.photoPreview.hidden = true;
  if (state.photoUrl) {
    URL.revokeObjectURL(state.photoUrl);
    state.photoUrl = null;
  }
}

function openEditor(item = null) {
  if (state.offline || !navigator.onLine) {
    showToast('Para cadastrar ou editar, conecte-se à internet.');
    return;
  }

  resetForm();
  state.selectedItem = item;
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

function openDetails(item) {
  state.selectedItem = item;
  elements.detailTitle.textContent = item.title;
  elements.detailContent.replaceChildren();

  const imagePath = safeImagePath(item.image_path);
  if (imagePath) {
    const image = document.createElement('img');
    image.className = 'detail-image';
    image.src = imagePath;
    image.alt = `Foto de ${item.title}`;
    elements.detailContent.append(image);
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
  const fileSelected = elements.photoInput.files.length > 0;
  elements.saveItemButton.disabled = true;

  try {
    const result = await api(item ? `/api/items/${item.id}` : '/api/items', {
      method: item ? 'PATCH' : 'POST',
      body: JSON.stringify(formPayload())
    });
    elements.editorDialog.close();
    resetForm();
    state.selectedItem = null;
    await loadItems();
    showToast(fileSelected
      ? 'Item salvo. A foto foi pré-visualizada, mas ainda não foi enviada ao servidor.'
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
      await storeOfflineSnapshot('categories', state.categories);
    } else {
      state.locations = [...state.locations, option]
        .sort((left, right) => left.name.localeCompare(right.name, 'pt-BR'));
      fillSelect(elements.locationFilter, state.locations, 'Todos');
      fillSelect(elements.itemLocation, state.locations, 'Sem local definido');
      elements.itemLocation.value = String(option.id);
      await storeOfflineSnapshot('locations', state.locations);
    }
    showToast(`${isCategory ? 'Categoria' : 'Local'} adicionado.`);
  } catch (error) {
    showToast(error.message);
  }
}

function changePhotoPreview() {
  const file = elements.photoInput.files[0];
  if (state.photoUrl) {
    URL.revokeObjectURL(state.photoUrl);
    state.photoUrl = null;
  }
  if (!file) {
    elements.photoPreview.hidden = true;
    return;
  }
  if (!file.type.startsWith('image/')) {
    elements.photoInput.value = '';
    showToast('Escolha um arquivo de imagem.');
    return;
  }

  state.photoUrl = URL.createObjectURL(file);
  elements.photoPreviewImage.src = state.photoUrl;
  elements.photoPreview.hidden = false;
}

function closeEditor() {
  elements.editorDialog.close();
  resetForm();
}

async function initialize() {
  setView(localStorage.getItem('collection-view') === 'list' ? 'list' : 'grid');
  updateConnectionStatus();

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/service-worker.js').catch((error) => {
      console.error('Não foi possível registrar o service worker.', error);
    });
  }

  try {
    await loadReferences();
    await loadItems();
  } catch (error) {
    if (isNetworkError(error)) {
      state.offline = true;
      updateConnectionStatus();
    }
    showError(error.message);
  }
}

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
elements.photoInput.addEventListener('change', changePhotoPreview);
document.querySelector('#removePhotoButton').addEventListener('click', () => {
  elements.photoInput.value = '';
  changePhotoPreview();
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
elements.photoPreviewImage.addEventListener('error', () => {
  elements.photoPreview.hidden = true;
  showToast('Não foi possível abrir esta imagem.');
});
window.addEventListener('online', () => {
  state.offline = false;
  updateConnectionStatus();
  loadReferences()
    .then(loadItems)
    .catch((error) => showError(error.message));
});
window.addEventListener('offline', async () => {
  state.offline = true;
  state.page = 1;
  updateConnectionStatus();
  try {
    const cached = await cacheGet('items');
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

initialize();
