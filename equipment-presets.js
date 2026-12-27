(function () {
 'use strict';
 const fields = { focal_length: '焦距', aperture: '光圈', shutter_speed: '快门', iso: 'ISO', credit: '署名', copyright: '版权' };
 const byId = id => document.getElementById(id);
 async function request(config, action, data) {
  const response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action, nonce: config.nonce, ...data }) });
  const result = await response.json();
  if (!response.ok || !result.success) throw new Error(result.data?.message || '操作失败，请刷新后重试。');
  return result.data;
 }
 const manager = byId('wdg-presets-form');
 if (manager && window.WDGEquipment) {
  const config = window.WDGEquipment, list = byId('wdg-presets-list'), status = byId('wdg-presets-status');
  let revision = config.revision, dirty = false, saving = false;
  const empty = () => { byId('wdg-presets-empty').hidden = !!list.children.length; };
  function summary(card) {
   const type = card.querySelector('[data-field=type]').value;
   card.querySelector('.wdg-preset-summary').textContent = (type === 'camera' ? '相机 · ' : '镜头 · ') + (card.querySelector('[data-field=name]').value || '未命名设备');
   const focal = card.querySelector('[data-exif=focal_length]').value, aperture = card.querySelector('[data-exif=aperture]').value, iso = card.querySelector('[data-exif=iso]').value;
   card.querySelector('.wdg-preset-values').textContent = [focal ? focal + ' mm' : '', aperture ? 'f/' + aperture : '', iso ? 'ISO ' + iso : ''].filter(Boolean).join(' · ') || '尚未设置默认参数';
  }
  function add(preset, open = false) {
   const card = byId('wdg-preset-template').content.firstElementChild.cloneNode(true);
   card.dataset.id = preset.id; card.open = open;
   ['type', 'name'].forEach(key => { card.querySelector('[data-field=' + key + ']').value = preset[key] || ''; });
   Object.keys(fields).forEach(key => { card.querySelector('[data-exif=' + key + ']').value = preset.exif?.[key] || ''; });
   card.addEventListener('input', () => { summary(card); dirty = true; status.textContent = '有未保存的修改。'; });
   card.querySelector('.wdg-preset-remove').onclick = () => { card.remove(); dirty = true; empty(); status.textContent = '预设已从列表移除，保存后生效。'; };
   list.append(card); summary(card); empty(); return card;
  }
  config.presets.forEach(p => add(p));
  byId('wdg-preset-add').onclick = () => {
   if (list.children.length >= 200) { status.textContent = '最多保存 200 个设备预设。'; return; }
   const card = add({ id: window.crypto?.randomUUID ? crypto.randomUUID() : 'new-' + Date.now() + '-' + Math.random().toString(36).slice(2), type: 'lens', name: '', exif: {} }, true);
   dirty = true; card.querySelector('[data-field=name]').focus(); status.textContent = '填写设备型号及需要联动的参数，留空项不会应用。';
  };
  manager.addEventListener('invalid', event => { const card = event.target.closest('details'); if (card) card.open = true; }, true);
  manager.onsubmit = async event => {
   event.preventDefault(); if (saving) return;
   const rows = [...list.children].map(card => ({ id: card.dataset.id, type: card.querySelector('[data-field=type]').value, name: card.querySelector('[data-field=name]').value.trim(), exif: Object.fromEntries(Object.keys(fields).map(key => [key, card.querySelector('[data-exif=' + key + ']').value.trim()])) }));
   saving = true; manager.setAttribute('aria-busy', 'true');
   const controls = [...manager.querySelectorAll('input,select,button')]; controls.forEach(e => { e.disabled = true; }); status.textContent = '正在保存…';
   try { const saved = await request(config, 'wdg_presets_save', { revision, presets: JSON.stringify(rows) }); revision = saved.revision; dirty = false; status.textContent = '已保存 ' + saved.presets.length + ' 个设备预设。'; }
   catch (error) { status.textContent = error.message; }
   finally { saving = false; manager.removeAttribute('aria-busy'); controls.forEach(e => { e.disabled = false; }); }
  };
  addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
  empty(); return;
 }
 const form = byId('wdg-edit-form');
 if (!form || !window.WDGAdmin) return;
 const config = window.WDGAdmin;
 let presets = config.presets || [];
 const owned = new Map();
 const input = key => form.elements.namedItem(key);
 const select = kind => byId('wdg-' + kind + '-preset');
 const applyButton = kind => byId('wdg-' + kind + '-apply');
 const status = byId('wdg-preset-status');
 function selected(kind) { return presets.find(p => p.id === select(kind).value && p.type === kind); }
 function sync() {
  ['camera', 'lens'].forEach(kind => {
   const picker = select(kind); picker.replaceChildren(new Option('选择预设，或直接输入型号', ''));
   presets.filter(p => p.type === kind).forEach(p => picker.add(new Option(p.name, p.id)));
   const match = presets.find(p => p.type === kind && p.name.toLocaleLowerCase() === input(kind).value.trim().toLocaleLowerCase());
   picker.value = match?.id || ''; applyButton(kind).disabled = !match;
  });
 }
 function apply(kind, force) {
  const preset = selected(kind); if (!preset) return;
  input(kind).value = preset.name;
  let changed = 0, kept = 0;
  // Changing presets can replace values supplied by the previous preset, but never a manual edit.
  for (const [key, previous] of owned) {
   if (previous.kind === kind && input(key).value === previous.value && !preset.exif[key]) { input(key).value = ''; owned.delete(key); }
  }
  Object.keys(fields).forEach(key => {
   const value = preset.exif[key]; if (value === undefined || value === '') return;
   const current = input(key).value.trim(), previous = owned.get(key);
   if (force || current === '' || (['aperture', 'focal_length', 'iso'].includes(key) && Number(current) === 0) || (previous && previous.value === current)) {
    input(key).value = value; owned.set(key, { value: input(key).value, kind }); changed++;
   } else kept++;
  });
  if (changed) form.querySelector('details').open = true;
  status.textContent = '已选择 ' + preset.name + '，' + (force ? '应用' : '补齐') + ' ' + changed + ' 项参数' + (kept ? '；保留 ' + kept + ' 项已有值，可点击“应用预设”覆盖。' : '。可继续手动调整，保存照片后生效。');
  applyButton(kind).disabled = false;
 }
 ['camera', 'lens'].forEach(kind => {
  select(kind).addEventListener('change', () => { applyButton(kind).disabled = !selected(kind); apply(kind, false); });
  applyButton(kind).onclick = () => apply(kind, true);
  input(kind).addEventListener('input', sync);
 });
 Object.keys(fields).forEach(key => input(key).addEventListener('input', () => owned.delete(key)));
 form.addEventListener('wdg:photoopened', () => { owned.clear(); status.textContent = ''; sync(); });
 byId('wdg-presets-refresh').onclick = async () => {
  const button = byId('wdg-presets-refresh'); button.disabled = true;
  try { const result = await request(config, 'wdg_presets_get', {}); config.presets = result.presets; config.presetsRevision = result.revision; document.dispatchEvent(new CustomEvent('wdg:presetsupdated', { detail: result })); status.textContent = '设备预设已刷新。'; }
  catch (error) { status.textContent = error.message; }
  finally { button.disabled = false; }
 };
 document.addEventListener('wdg:presetsupdated', event => { presets = event.detail.presets; sync(); });
 sync();
}());
