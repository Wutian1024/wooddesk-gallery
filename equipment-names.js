/* global WDGNames */
(() => {
    'use strict';
    const c = WDGNames, list = document.getElementById('wdg-names-list'), form = document.getElementById('wdg-names-form');
    const status = document.getElementById('wdg-names-status'), empty = document.getElementById('wdg-names-empty');
    const importButton = document.getElementById('wdg-names-import');
    let revision = c.revision, dirty = false, saving = false;
    const normalize = value => value.trim().toLocaleLowerCase();
    function rows() {
        return [...list.children].map(tr => ({ type: tr.querySelector('select').value, name: tr.querySelector('input:not([type=checkbox])').value.trim(), aliases: tr.querySelector('textarea').value.split('\n').map(s => s.trim()).filter(Boolean) }));
    }
    function unconfigured() {
        const covered = new Set();
        for (const row of rows()) for (const alias of [row.name, ...row.aliases]) covered.add(row.type + ':' + normalize(alias));
        const found = [];
        for (const [type, values] of Object.entries(c.found)) for (const value of values) {
            const key = type + ':' + normalize(value.name);
            if (!covered.has(key)) { found.push({ type, name: value.name, aliases: [value.name] }); covered.add(key); }
        }
        return found;
    }
    function refresh() {
        empty.hidden = list.children.length > 0;
        const count = unconfigured().length;
        importButton.disabled = saving || count === 0;
        importButton.textContent = '从照片导入未配置设备' + (count ? '（' + count + '）' : '');
    }
    function changed(message) { dirty = true; status.textContent = message; refresh(); }
    function add(row) {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td><input type="checkbox" aria-label="选择设备"></td><td><select aria-label="设备类型"><option value="camera">相机</option><option value="lens">镜头</option></select></td><td><input class="regular-text" aria-label="前端显示名称" required maxlength="160"></td><td><textarea rows="3" cols="40" aria-label="匹配的原始名称／别名"></textarea></td><td><button type="button" class="button-link-delete">删除规则</button></td>';
        tr.querySelector('select').value = row.type;
        tr.querySelector('input:not([type=checkbox])').value = row.name;
        tr.querySelector('textarea').value = row.aliases.join('\n');
        tr.querySelector('button').onclick = () => { tr.remove(); changed('规则已移除，点击“保存所有名称规则”后生效；刷新后不会自动补回。'); };
        list.append(tr);
    }
    // Discovered EXIF names are sources to import, not saved rules to recreate on every visit.
    c.rows.forEach(add); refresh();
    importButton.onclick = () => {
        const found = unconfigured(); found.forEach(add);
        changed('已导入 ' + found.length + ' 个设备，可修改名称或合并，点击“保存所有名称规则”后生效。');
    };
    document.getElementById('wdg-names-add').onclick = () => {
        add({ type: 'lens', name: '', aliases: [] }); changed('有未保存的修改。');
        list.lastElementChild.querySelector('input:not([type=checkbox])').focus();
    };
    form.addEventListener('input', event => {
        if (event.target.type === 'checkbox' || event.target.id === 'wdg-names-target') return;
        changed('有未保存的修改。');
    });
    document.getElementById('wdg-names-merge').onclick = () => {
        const selected = [...list.children].filter(tr => tr.querySelector('input[type=checkbox]').checked);
        const target = document.getElementById('wdg-names-target').value.trim();
        if (selected.length < 2 || !target) { status.textContent = '请至少选择两个设备，并填写合并后的显示名称。'; return; }
        const type = selected[0].querySelector('select').value;
        if (selected.some(tr => tr.querySelector('select').value !== type)) { status.textContent = '相机与镜头不能互相合并。'; return; }
        const aliases = new Map();
        for (const tr of selected) for (const alias of [tr.querySelector('input:not([type=checkbox])').value, ...tr.querySelector('textarea').value.split('\n')]) {
            if (alias.trim()) aliases.set(normalize(alias), alias.trim());
        }
        selected.forEach(tr => tr.remove()); add({ type, name: target, aliases: [...aliases.values()] });
        changed('已合并 ' + selected.length + ' 个名称，保存后生效。');
    };
    form.onsubmit = async event => {
        event.preventDefault(); if (saving) return;
        const data = rows(); saving = true;
        form.querySelectorAll('input,select,textarea,button').forEach(el => el.disabled = true);
        status.textContent = '正在保存…';
        try {
            const response = await fetch(c.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'wdg_names_save', nonce: c.nonce, revision, rows: JSON.stringify(data) }) });
            const result = await response.json();
            if (!result.success) throw Error(result.data?.message || '保存失败');
            revision = result.data.revision; list.replaceChildren(); result.data.rows.forEach(add);
            dirty = false; status.textContent = '名称规则已保存，前端展示和筛选已统一。';
        } catch (error) { status.textContent = error.message; }
        finally {
            saving = false; form.querySelectorAll('input,select,textarea,button').forEach(el => el.disabled = false); refresh();
        }
    };
    addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
})();
