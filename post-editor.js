(function (plugins, editor, editPost, data, element, components, i18n) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	// WordPress 6.6+ exposes the panel from wp.editor (works in the post and site editors).
	var Panel = (editor && editor.PluginDocumentSettingPanel) || (editPost && editPost.PluginDocumentSettingPanel);
	var Toggle = components.ToggleControl;
	var Select = components.SelectControl;
	var Textarea = components.TextareaControl;
	var META_DISABLED = '_dark_palette_disabled';

	if (!Panel) {
		return;
	}

	function DarkModePanel() {
		var meta = data.useSelect(function (select) {
			return select('core/editor').getEditedPostAttribute('meta');
		}, []);
		var editPostAction = data.useDispatch('core/editor').editPost;

		// Post types without "custom-fields" support (and templates in the site
		// editor) do not expose this meta over REST, so changes could not be saved.
		if (!meta || !Object.prototype.hasOwnProperty.call(meta, META_DISABLED)) {
			return null;
		}

		var disabled = Boolean(meta._dark_palette_disabled);
		var behavior = meta._dark_palette_disabled_behavior || '';
		var message = meta._dark_palette_disabled_message || '';

		function save(patch) {
			editPostAction({ meta: Object.assign({}, meta, patch) });
		}

		var children = [
			el(Toggle, {
				key: 'toggle',
				__nextHasNoMarginBottom: true,
				label: __('Disable dark mode for this entry', 'dark-palette'),
				help: disabled
					? __('This entry will always use the light appearance.', 'dark-palette')
					: __('Visitors may use Light, Dark or Auto on this entry.', 'dark-palette'),
				checked: disabled,
				onChange: function (value) { save({ _dark_palette_disabled: value }); }
			})
		];

		if (disabled) {
			children.push(el(Select, {
				key: 'behavior',
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				label: __('When dark mode is unavailable', 'dark-palette'),
				value: behavior,
				options: [
					{ label: __('Use global default', 'dark-palette'), value: '' },
					{ label: __('Hide the toggle', 'dark-palette'), value: 'hide' },
					{ label: __('Show an information message', 'dark-palette'), value: 'message' },
					{ label: __('Show a disabled toggle and message', 'dark-palette'), value: 'disabled' }
				],
				onChange: function (value) { save({ _dark_palette_disabled_behavior: value }); }
			}));
			children.push(el(Textarea, {
				key: 'message',
				__nextHasNoMarginBottom: true,
				label: __('Custom message', 'dark-palette'),
				help: __('Leave empty to use the predefined global message.', 'dark-palette'),
				value: message,
				onChange: function (value) { save({ _dark_palette_disabled_message: value }); }
			}));
		}

		return el(Panel, {
			name: 'dark-palette-settings',
			title: __('Dark Palette', 'dark-palette'),
			className: 'dark-palette-document-settings'
		}, children);
	}

	plugins.registerPlugin('dark-palette-post-settings', { render: DarkModePanel, icon: 'admin-appearance' });
})(window.wp.plugins, window.wp.editor, window.wp.editPost, window.wp.data, window.wp.element, window.wp.components, window.wp.i18n);
