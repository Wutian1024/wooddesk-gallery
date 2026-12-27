/* global WDGAdmin, wp */
(function () {
    'use strict';
    const config = WDGAdmin;
    const $ = (id) => document.getElementById(id);
    const grid = $('wdg-grid');
    const editor = $('wdg-editor');
    const form = $('wdg-edit-form');
    const selected = new Set();
    const statuses = { draft: '草稿', publish: '已发布', pending: '待审核', private: '私密', trash: '回收站' };
    let page = 1;
    let listRequest = 0;
    let editing = null;
    let saving = false;
    let equipmentBusy = false;
    function node(tag, text, className) {
        const el = document.createElement(tag);
        if (text !== undefined) el.textContent = text;
        if (className) el.className = className;
        return el;
    }
    function notice(text, error = false) {
        $('wdg-notice').textContent = text;
        $('wdg-notice').classList.toggle('wdg-error', error);
    }
    function photoChecks(photo) {
        const positive = value => {
            const text = String(value ?? '').trim();
            return /^[+]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(text) && Number.isFinite(Number(text)) && Number(text) > 0;
        };
        const shutter = String(photo.exif?.shutter_speed ?? '').trim().replace(/\s*s$/i, '').trim();
        const fraction = shutter.match(/^(\d{1,18})\s*\/\s*(\d{1,18})$/);
        const shutterValid = fraction ? positive(fraction[1]) && positive(fraction[2]) : positive(shutter);
        const missing = [];
        for (const [key, label] of [['aperture', '光圈'], ['shutter_speed', '快门'], ['focal_length', '焦距'], ['iso', 'ISO']]) {
            if (!(key === 'shutter_speed' ? shutterValid : positive(photo.exif?.[key]))) missing.push(label);
        }
        const checks = node('div', undefined, 'wdg-card-checks');
        checks.setAttribute('role', 'group'); checks.setAttribute('aria-label', '参数检查');
        for (const [label, valid, detail] of [
            ['相机型号', String(photo.camera ?? '').trim() !== '', ''],
            ['镜头型号', String(photo.lens ?? '').trim() !== '', ''],
            ['参数', missing.length === 0, missing.length ? '缺少或无效：' + missing.join('、') : '光圈、快门、焦距、ISO 均已填写']
        ]) {
            const row = node('span', label + (valid ? '√' : '×'), 'wdg-card-check' + (valid ? '' : ' is-missing'));
            row.title = detail || (valid ? '已填写' : '未填写');
            row.setAttribute('aria-label', label + (valid ? '完整' : '缺失') + (detail ? '，' + detail : ''));
            checks.append(row);
        }
        return checks;
    }
    async function api(task, data = {}, action = 'wdg_manage') {
        const body = new URLSearchParams({ action, nonce: config.nonce, task, ...data });
        const response = await fetch(config.url, { method: 'POST', body, credentials: 'same-origin' });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || '操作失败，请刷新页面后重试。');
        return result.data;
    }
    function updateTagCount() {
        $('wdg-tag-count').textContent = '已选 ' + document.querySelectorAll('#wdg-tag-options input:checked').length + ' 个标签';
    }
    function filterTags() {
        const query = $('wdg-tag-search').value.trim().toLocaleLowerCase();
        for (const label of $('wdg-tag-options').children) label.hidden = !label.textContent.toLocaleLowerCase().includes(query);
    }
    async function refreshTags() {
        const chosen = new Set([...document.querySelectorAll('#wdg-tag-options input:checked')].map(input => input.value));
        $('wdg-tags-refresh').disabled = true; $('wdg-tag-status').textContent = '正在读取摄影标签…';
        try {
            const result = await api('tag_options'); $('wdg-tag-options').replaceChildren();
            for (const tag of result.tags) {
                const label = document.createElement('label'), input = document.createElement('input');
                input.type = 'checkbox'; input.value = String(tag.id); input.checked = chosen.has(String(tag.id));
                input.addEventListener('change', updateTagCount); label.append(input, document.createTextNode(tag.name)); $('wdg-tag-options').append(label);
            }
            $('wdg-tag-status').textContent = result.tags.length ? '可多选；新建标签后点击“刷新标签”。' : '暂无摄影标签，可先在“摄影标签”中新建，或填写上方补充标签。';
            updateTagCount(); filterTags();
        } catch (error) { $('wdg-tag-status').textContent = error.message; }
        finally { $('wdg-tags-refresh').disabled = false; }
    }
    $('wdg-tag-search').addEventListener('input', filterTags);
    $('wdg-tags-refresh').onclick = refreshTags;
    $('wdg-tags-clear').onclick = () => { document.querySelectorAll('#wdg-tag-options input').forEach(input => input.checked = false); updateTagCount(); };
    let tagBusy = false;
    function updateTagButton() { $('wdg-apply-tags').disabled = tagBusy || selected.size === 0; }
    $('wdg-apply-tags').onclick = async () => {
        tagBusy = true; updateTagButton();
        try { await batch('tags', [...selected]); } catch (error) { notice(error.message, true); }
        finally { tagBusy = false; updateTagButton(); }
    };
    refreshTags();
    function count() {
        updateTagButton();
        $('wdg-count').textContent = '已选择 ' + selected.size + ' 张';
        $('wdg-apply-location').disabled = selected.size === 0;
        $('wdg-delete-selected').disabled = selected.size === 0;
        updateEquipmentButton();
        const inputs = [...grid.querySelectorAll('input[type=checkbox]')];
        inputs.forEach((input) => { const card = input.closest('.wdg-card'); card.classList.toggle('is-selected', input.checked); card.querySelector('.wdg-open')?.setAttribute('aria-pressed', String(input.checked)); });
        $('wdg-select-all').checked = inputs.length > 0 && inputs.every((input) => input.checked);
        $('wdg-select-all').indeterminate = inputs.some((input) => input.checked) && !inputs.every((input) => input.checked);
    }
    async function batch(operation, ids) {
        if (!ids.length) throw new Error('请先选择照片。');
        if (operation === 'delete' && !window.confirm('永久删除所选的 ' + ids.length + ' 张照片及其对应的媒体库图片文件（含原图和缩略图）？此操作无法恢复。')) return;
        const result = await api('bulk', { ids: ids.join(','), operation, tags: $('wdg-bulk-tags').value, tag_ids: [...document.querySelectorAll('#wdg-tag-options input:checked')].map(input => input.value).join(','), tag_mode: $('wdg-tag-mode').value, province: $('wdg-bulk-province').value, city: $('wdg-bulk-city').value, location_mode: $('wdg-location-mode').value, camera_preset: $('wdg-bulk-camera').value, lens_preset: $('wdg-bulk-lens').value, preset_mode: $('wdg-bulk-preset-mode').value, preset_revision: config.presetsRevision || '' });
        notice(operation === 'equipment' ? '已处理 ' + result.count + ' 张照片，其中更新 ' + result.changed + ' 张；' + ($('wdg-bulk-preset-mode').value === 'fill' ? '补齐' : '更新') + ' ' + result.exif_changes + ' 项参数，保留 ' + result.kept + ' 项已有参数。' : '已完成 ' + result.count + ' 张照片的操作。');
        await load();
        return true;
    }
    function updateEquipmentButton() {
        $('wdg-apply-equipment').disabled = equipmentBusy || selected.size === 0 || (!$('wdg-bulk-camera').value && !$('wdg-bulk-lens').value);
    }
    function equipmentPreview() {
        const chosen = ['camera', 'lens'].map(kind => (config.presets || []).find(p => p.type === kind && p.id === $('wdg-bulk-' + kind).value)).filter(Boolean);
        const values = Object.assign({}, ...chosen.map(p => p.exif || {}));
        const labels = { focal_length: '焦距', aperture: '光圈', shutter_speed: '快门', iso: 'ISO', credit: '署名', copyright: '版权' };
        const parameters = Object.entries(values).filter(([key, value]) => labels[key] && value !== '').map(([key, value]) => labels[key] + '：' + (key === 'aperture' ? 'f/' : '') + value + (key === 'focal_length' ? ' mm' : ''));
        $('wdg-bulk-preset-preview').textContent = chosen.length ? '将设置：' + chosen.map(p => (p.type === 'camera' ? '相机 ' : '镜头 ') + p.name).join(' / ') + '。' + (parameters.length ? '联动参数：' + parameters.join('；') + '。' : '此预设仅设置设备型号。') : '请选择要应用的设备预设。';
        updateEquipmentButton();
    }
    function syncBulkPresets() {
        ['camera', 'lens'].forEach(kind => {
            const select = $('wdg-bulk-' + kind), previous = select.value;
            select.replaceChildren(new Option(kind === 'camera' ? '不修改相机' : '不修改镜头', ''));
            (config.presets || []).filter(p => p.type === kind).forEach(p => select.add(new Option(p.name, p.id)));
            select.value = [...select.options].some(p => p.value === previous) ? previous : '';
        });
        equipmentPreview();
    }
    ['camera', 'lens'].forEach(kind => $('wdg-bulk-' + kind).addEventListener('change', equipmentPreview));
    $('wdg-bulk-presets-refresh').onclick = async () => {
        const button = $('wdg-bulk-presets-refresh'); button.disabled = true;
        try {
            const result = await api('presets', {}, 'wdg_presets_get');
            config.presets = result.presets; config.presetsRevision = result.revision;
            document.dispatchEvent(new CustomEvent('wdg:presetsupdated', { detail: result }));
            notice('设备预设已刷新，请确认所选设备后应用。');
        } catch (e) { notice(e.message, true); } finally { button.disabled = false; }
    };
    document.addEventListener('wdg:presetsupdated', event => { config.presets = event.detail.presets; config.presetsRevision = event.detail.revision; syncBulkPresets(); });
    $('wdg-apply-equipment').onclick = async () => {
        if (equipmentBusy) return;
        const ids = [...selected]; equipmentBusy = true; $('wdg-equipment-bulk').disabled = true; updateEquipmentButton();
        try { await batch('equipment', ids); }
        catch (e) { notice(e.message, true); }
        finally { equipmentBusy = false; $('wdg-equipment-bulk').disabled = false; updateEquipmentButton(); }
    };
    syncBulkPresets();
    async function load() {
        const request = ++listRequest;
        grid.setAttribute('aria-busy', 'true');
        try {
            const filters = Object.fromEntries(new FormData($('wdg-filters')));
            const result = await api('list', { ...filters, page });
            if (request !== listRequest) return;
            if (page > Math.max(1, result.pages)) { page = Math.max(1, result.pages); return load(); }
            selected.clear(); grid.replaceChildren();
            result.photos.forEach((photo) => {
                const card = node('article', undefined, 'wdg-card');
                const label = node('label');
                const checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.dataset.id = photo.id;
                checkbox.setAttribute('aria-label', '选择 ' + photo.title);
                checkbox.onchange = () => { if (checkbox.checked) selected.add(photo.id); else selected.delete(photo.id); count(); };
                label.append(checkbox); card.append(label);
                const open = node('button', undefined, 'wdg-open'); open.type = 'button'; open.setAttribute('aria-label', '选择 ' + photo.title); open.setAttribute('aria-pressed', 'false'); open.title = '点击选择照片，使用下方编辑按钮修改信息';
                const image = document.createElement('img'); image.src = photo.thumb || ''; image.alt = photo.title; image.loading = 'lazy';
                open.append(image); open.onclick = () => checkbox.click(); card.append(open);
                const body = node('div', undefined, 'wdg-card-body'); body.append(node('h3', photo.title || '未命名照片'), node('p', (statuses[photo.status] || photo.status) + ' · ' + (photo.date || '拍摄日期未记录')));
                if(photo.location) body.append(node('p',photo.location,'wdg-location-label'));
                if (Array.isArray(photo.tags) && photo.tags.length) {
                    const tags = node('div', undefined, 'wdg-card-tags'); tags.setAttribute('role', 'list'); tags.setAttribute('aria-label', '摄影标签');
                    for (const name of photo.tags) { const tag = node('span', '# ' + name, 'wdg-card-tag'); tag.setAttribute('role', 'listitem'); tags.append(tag); }
                    body.append(tags);
                }
                const actions = node('div', undefined, 'wdg-card-actions');
                const editButton = node('button', '编辑', 'button'); editButton.type = 'button'; editButton.onclick = () => edit(photo.id);
                const trash = node('button', '永久删除', 'button wdg-trash'); trash.type = 'button';
                trash.onclick = () => batch('delete', [photo.id]).catch((e) => notice(e.message, true));
                if (photo.status === 'trash') { const restore = node('button', '恢复', 'button'); restore.type = 'button'; restore.onclick = () => batch('restore', [photo.id]).catch((e) => notice(e.message, true)); actions.append(restore); }
                actions.append(editButton, trash);
                const footer = node('div', undefined, 'wdg-card-footer'); footer.append(actions, photoChecks(photo));
                body.append(footer); card.append(body); grid.append(card);
            });
            if (!result.photos.length) grid.append(node('p', '没有符合筛选条件的照片。'));
            $('wdg-summary').textContent = result.total + ' 张照片 · 第 ' + page + ' / ' + Math.max(1, result.pages) + ' 页';
            const prev = node('button', '上一页', 'button'); prev.disabled = page <= 1; prev.onclick = () => { page--; load(); };
            const next = node('button', '下一页', 'button'); next.disabled = page >= result.pages; next.onclick = () => { page++; load(); };
            $('wdg-pages').replaceChildren(prev, node('span', String(page)), next); count();
        } catch (e) { notice(e.message, true); } finally { if (request === listRequest) grid.setAttribute('aria-busy', 'false'); }
    }
    async function edit(id) {
        const photoId = Number(id);
        if (!Number.isSafeInteger(photoId) || photoId <= 0) {
            notice('请选择有效的照片记录。', true);
            return;
        }
        try {
            const photo = await api('get', { photo_id: photoId }); editing = photo;
            if (photo.status === 'trash') { notice('请先从回收站恢复，再编辑照片。', true); return; }
            notice('');
            form.elements.namedItem('photo_id').value = String(photo.id);
            ['title', 'description', 'date', 'camera', 'lens', 'province', 'city', 'status'].forEach((key) => { form.elements.namedItem(key).value = photo[key] ?? ''; });
            form.elements.tags.value = photo.tags.join(', ');
            Object.entries(photo.exif).forEach(([key, value]) => { if (form.elements[key]) form.elements[key].value = value; });
            $('wdg-preview').src = photo.image || ''; $('wdg-preview').alt = photo.title;
            $('wdg-attachment-info').textContent = '照片记录 #' + photo.id + ' · 媒体附件 #' + photo.attachment;
            $('wdg-edit-status').textContent = '';
            $('wdg-name-display').textContent = '前端显示：' + (photo.display_camera || '相机未记录') + ' · ' + (photo.display_lens || '镜头未记录') + '。上方输入框保留原始名称。';
            form.dispatchEvent(new CustomEvent('wdg:photoopened'));
            [...form.elements.status.options].forEach((option) => { option.disabled = !config.canPublish && ['publish', 'private'].includes(option.value); });
            if (!editor.open) editor.showModal();
        } catch (e) { notice(e.message, true); }
    }
    form.onsubmit = async (event) => {
        event.preventDefault(); if (saving) return; saving = true; $('wdg-save').disabled = true;
        try { if (!editing || !Number.isSafeInteger(Number(editing.id)) || Number(editing.id) <= 0) throw new Error('照片记录 ID 无效，请重新打开编辑面板。'); await api('save', { ...Object.fromEntries(new FormData(form)), photo_id: String(editing.id) }); $('wdg-edit-status').textContent = '照片已保存。'; await load(); }
        catch (e) { $('wdg-edit-status').textContent = e.message; }
        finally { saving = false; $('wdg-save').disabled = false; }
    };
    $('wdg-close').onclick = () => { if (!saving) editor.close(); };
    $('wdg-reread').onclick = async () => {
        if (!editing || saving || !form.reportValidity()) return;
        saving = true; $('wdg-reread').disabled = true; $('wdg-save').disabled = true;
        try {
            const photoId = String(editing.id);
            await api('save', { ...Object.fromEntries(new FormData(form)), photo_id: photoId });
            const result = await api('reread', { photo_id: photoId });
            await edit(result.photo.id); await load();
            $('wdg-edit-status').textContent = '已重新读取原图，仅补齐空字段。镜头来源：' + (result.source.lens_field || '未记录');
        } catch (e) { $('wdg-edit-status').textContent = e.message; }
        finally { saving = false; $('wdg-reread').disabled = false; $('wdg-save').disabled = false; }
    };
    editor.addEventListener('cancel', (e) => { if (saving) e.preventDefault(); });
    $('wdg-trash').onclick = async () => { if (!editing || saving) return; try { if (await batch('delete', [editing.id])) editor.close(); } catch (e) { $('wdg-edit-status').textContent = e.message; } };
    $('wdg-filters').onsubmit = (event) => { event.preventDefault(); page = 1; load(); };
    $('wdg-select-all').onchange = (event) => { grid.querySelectorAll('input[type=checkbox]').forEach((input) => { input.checked = event.target.checked; if (input.checked) selected.add(+input.dataset.id); else selected.delete(+input.dataset.id); }); count(); };
    $('wdg-location-mode').addEventListener('change',()=>{const clear=$('wdg-location-mode').value==='clear';$('wdg-bulk-province').disabled=clear;$('wdg-bulk-city').disabled=clear;});
    $('wdg-apply-location').onclick = async () => { $('wdg-apply-location').disabled = true; try { await batch('location', [...selected]); } catch(e) { notice(e.message, true); } finally { $('wdg-apply-location').disabled = selected.size === 0; } };
    $('wdg-delete-selected').onclick = async () => { const button = $('wdg-delete-selected'); button.disabled = true; try { await batch('delete', [...selected]); } catch (e) { notice(e.message, true); } finally { button.disabled = selected.size === 0; } };
    $('wdg-apply').onclick = async () => { $('wdg-apply').disabled = true; try { await batch($('wdg-operation').value, [...selected]); } catch (e) { notice(e.message, true); } finally { $('wdg-apply').disabled = false; } };
    function uploadRow(name) {
        const row = node('li'); const progress = document.createElement('progress'); progress.max = 100; progress.value = 0; progress.setAttribute('aria-label', name + ' 上传进度');
        const status = node('span', '等待上传'); row.append(node('strong', name), progress, status); $('wdg-upload-list').append(row);
        return { row, progress, status };
    }
    function successRow(ui, result) {
        ui.progress.value = 100; ui.status.textContent = result.existing ? '已存在，未重复创建（' + (statuses[result.photo.status] || result.photo.status) + '）' : '已成功添加 · ' + (statuses[result.photo.status] || result.photo.status);
        const button = node('button', '编辑照片', 'button'); button.type = 'button'; button.onclick = () => edit(result.photo.id); ui.row.append(button);
    }
    function upload(file, ui) {
        return new Promise((resolve) => {
            if (file.size > config.maxSize) { ui.status.textContent = '失败：超过站点上传大小限制'; ui.row.classList.add('wdg-error'); resolve(); return; }
            if (config.chunkUpload && file.size > Number(config.chunkUpload.directLimit)) { uploadChunks(file, ui).finally(resolve); return; }
            const xhr = new XMLHttpRequest(); const body = new FormData();
            const uploadId = window.crypto?.randomUUID?.() || Date.now().toString(16) + Math.random().toString(16).slice(2);
            body.append('upload_id', uploadId);
            body.append('action', 'wdg_manage'); body.append('task', 'upload'); body.append('nonce', config.nonce); body.append('photo', file);
            xhr.open('POST', config.url); xhr.timeout = 300000;
            xhr.upload.onprogress = (event) => { if (event.lengthComputable) { ui.progress.value = event.loaded / event.total * 100; ui.status.textContent = Math.round(ui.progress.value) + '% 上传中'; } };
            xhr.upload.onload = () => { ui.status.textContent = '上传完成，正在读取元数据并建立记录…'; };
            const fail = (message) => { ui.status.textContent = '失败：' + message + '（编号 ' + (xhr.getResponseHeader('X-WDG-Upload-ID') || uploadId) + '）'; ui.row.classList.add('wdg-error'); resolve(); };
            xhr.onload = () => {
                let result;
                try { result = JSON.parse(xhr.responseText); }
                catch (e) { fail(xhr.status >= 500 ? '服务器处理图片失败（HTTP ' + xhr.status + '），请联系管理员检查图片处理资源与日志' : xhr.status === 413 ? '文件超过服务器允许的上传大小（HTTP 413）' : '服务器未返回有效响应（HTTP ' + xhr.status + '）'); return; }
                if (!result?.success) { fail(result?.data?.message || '服务器拒绝上传'); return; }
                if (!result.data?.photo?.id) { fail('服务器返回的照片记录不完整，请刷新照片管理页检查'); return; }
                successRow(ui, result.data); resolve();
            };
            xhr.onerror = () => fail('网络异常'); xhr.ontimeout = () => fail('上传超时'); xhr.onabort = () => fail('上传已取消'); xhr.send(body);
        });
    }
    async function uploadChunks(file, ui) {
        const uploadId = window.crypto?.randomUUID?.() || Date.now().toString(16) + Math.random().toString(16).slice(2);
        const size = Number(config.chunkUpload.chunkSize), chunks = Math.ceil(file.size / size);
        let attachment = 0;
        try {
            for (let chunk = 0; chunk < chunks; chunk++) {
                const offset = chunk * size, blob = file.slice(offset, Math.min(offset + size, file.size));
                const final = chunk === chunks - 1;
                const result = await new Promise((resolve, reject) => {
                    const xhr = new XMLHttpRequest(), body = new FormData();
                    for (const [key, value] of Object.entries({ action: 'bfu_chunker', wdg_gallery: '1', nonce: config.nonce, _wpnonce: config.chunkUpload.nonce, upload_id: uploadId, wdg_original_name: file.name, wdg_total: file.size, chunk, chunks })) body.append(key, value);
                    body.append('async-upload', blob, file.name);
                    xhr.open('POST', config.url); xhr.timeout = 300000;
                    xhr.upload.onprogress = event => { if (event.lengthComputable) { const percent = Math.min(100, (offset + event.loaded / event.total * blob.size) / file.size * 100); ui.progress.value = percent; ui.status.textContent = '分块上传 ' + (chunk + 1) + '/' + chunks + ' · ' + Math.round(percent) + '%'; } };
                    xhr.upload.onload = () => { if (final) ui.status.textContent = '上传完成，正在生成预览并建立记录…'; };
                    xhr.onload = () => {
                        let data; const text = xhr.responseText.trim();
                        try { if (text && text !== '0') data = JSON.parse(text); } catch (e) { reject(new Error('服务器未返回有效响应（HTTP ' + xhr.status + '）')); return; }
                        if (xhr.status < 200 || xhr.status >= 300 || data?.success === false) { reject(new Error(data?.data?.message || '分块上传失败（HTTP ' + xhr.status + '）')); return; }
                        if (final && (!data?.success || !data.data?.id)) { reject(new Error('服务器未返回完整的媒体记录，请刷新媒体库检查')); return; }
                        if (!final && text && text !== '0') { reject(new Error('分块上传响应异常，请重新选择图片')); return; }
                        resolve(data);
                    };
                    xhr.onerror = () => reject(new Error('分块传输中断，请检查网络后重新上传'));
                    xhr.ontimeout = () => reject(new Error('分块上传或图片处理超时'));
                    xhr.onabort = () => reject(new Error('上传已取消'));
                    xhr.send(body);
                });
                if (final) attachment = result.data.id;
            }
            successRow(ui, await api('create', { attachment }));
        } catch (e) {
            ui.status.textContent = '失败：' + e.message + '（编号 ' + uploadId + '）'; ui.row.classList.add('wdg-error');
            if (attachment) {
                const retry = node('button', '从已上传文件建立记录', 'button'); retry.type = 'button';
                retry.onclick = async () => { retry.disabled = true; try { successRow(ui, await api('create', { attachment })); ui.row.classList.remove('wdg-error'); retry.remove(); await load(); } catch (error) { ui.status.textContent = '失败：' + error.message; retry.disabled = false; } }; ui.row.append(retry);
            }
        }
    }
    // Queue files serially to avoid races and provide an explicit state per file.
    let queue = Promise.resolve();
    function enqueue(files) {
        [...files].forEach((file) => { const ui = uploadRow(file.name); queue = queue.then(() => upload(file, ui)).then(() => load()); });
    }
    const drop = $('wdg-drop');
    if (drop) {
        $('wdg-files-button').onclick = () => $('wdg-files').click();
        $('wdg-files').onchange = (event) => { enqueue(event.target.files); event.target.value = ''; };
        ['dragenter', 'dragover'].forEach((name) => drop.addEventListener(name, (event) => { event.preventDefault(); drop.classList.add('drag'); }));
        ['dragleave', 'drop'].forEach((name) => drop.addEventListener(name, (event) => { event.preventDefault(); drop.classList.remove('drag'); }));
        drop.addEventListener('drop', (event) => enqueue(event.dataTransfer.files));
        $('wdg-media').onclick = () => {
            const frame = wp.media({ title: '选择照片', multiple: true, library: { type: 'image' }, button: { text: '建立照片记录' } });
            frame.on('select', () => {
                frame.state().get('selection').each((attachment) => {
                    const ui = uploadRow(attachment.get('filename') || attachment.get('title') || '照片'); ui.status.textContent = '等待建立记录';
                    queue = queue.then(async () => { try { successRow(ui, await api('create', { attachment: attachment.id })); } catch (e) { ui.status.textContent = '失败：' + e.message; ui.row.classList.add('wdg-error'); } await load(); });
                });
            });
            frame.open();
        };
    }
    if (Object.hasOwn(statuses, config.status)) $('wdg-filters').elements.status.value = config.status;
    load();
    // wp_localize_script serializes 0 as the truthy string "0".
    // Only an explicit positive photo ID should open the editor on page load.
    const initialPhotoId = Number(config.photo);
    if (Number.isSafeInteger(initialPhotoId) && initialPhotoId > 0) edit(initialPhotoId);
}());
