/* global wp */
(function (wordpress) {
    'use strict';

    const { blocks, blockEditor, components, element } = wordpress;
    const { createElement: el } = element;
    const modes = [
        { label: '完整画廊', value: 'full' },
        { label: '近期照片', value: 'recent' },
    ];

    blocks.registerBlockType('wdg/photo-gallery', {
        apiVersion: 2,
        title: '摄影画廊',
        description: '显示可筛选的完整画廊，或展示最新的三张照片。',
        category: 'media',
        icon: 'camera',
        keywords: ['摄影', '相册', '照片'],
        attributes: { mode: { type: 'string', enum: ['full', 'recent'], default: 'full' } },
        supports: { html: false },
        edit({ attributes, setAttributes }) {
            const props = blockEditor.useBlockProps();
            return el('div', props,
                el(components.Placeholder, { icon: 'camera', label: '摄影画廊' },
                    el(components.SelectControl, {
                        label: '展示方式',
                        value: attributes.mode,
                        options: modes,
                        onChange: (mode) => setAttributes({ mode }),
                    })
                )
            );
        },
        save() { return null; },
    });
})(wp);
