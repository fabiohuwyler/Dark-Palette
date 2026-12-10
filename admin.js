/* Dark Palette settings screen: editor-style colour pickers, live preview and "Use suggestion" buttons. */
(function (wp) {
	'use strict';

	var settings = window.darkPaletteSettings || { themeColors: [], labels: {} };
	var rows = [];

	function normalise(value) {
		value = String(value || '').trim().toLowerCase();
		if (/^#[0-9a-f]{3}$/.test(value)) {
			value = '#' + value[1] + value[1] + value[2] + value[2] + value[3] + value[3];
		}
		if (/^#[0-9a-f]{8}$/.test(value)) {
			value = value.slice(0, 7); // The option stores opaque colours only.
		}
		return /^#[0-9a-f]{6}$/.test(value) ? value : '';
	}

	/** Swatch groups shown in every picker: the theme palette, then the dark counterparts chosen so far. */
	function paletteGroups() {
		var groups = [];
		if (settings.themeColors.length) {
			groups.push({
				name: settings.labels.theme || 'Theme',
				colors: settings.themeColors.map(function (item) {
					return { name: item.name, color: item.color };
				})
			});
		}
		groups.push({
			name: settings.labels.dark || 'Dark',
			colors: rows.map(function (row) {
				return { name: row.label, color: row.input.value };
			})
		});
		return groups;
	}

	/** Mount WordPress's own colour palette (as used in the block editor) for one row. */
	function mountPicker(row) {
		var components = wp && wp.components;
		var element = wp && wp.element;
		if (!row.mount || !components || !element || !element.createRoot || !components.ColorPalette || !components.Dropdown) {
			return;
		}

		var el = element.createElement;
		var root = element.createRoot(row.mount);
		var toggleId = 'dark-palette-toggle-' + row.slug;

		row.render = function () {
			var value = row.input.value;
			root.render(el(components.Dropdown, {
				className: 'dark-palette-color-dropdown',
				popoverProps: { placement: 'bottom-start', offset: 8 },
				renderToggle: function (toggle) {
					return el(components.Button, {
						id: toggleId,
						className: 'dark-palette-color-toggle',
						'aria-expanded': toggle.isOpen,
						'aria-labelledby': 'dark-palette-label-' + row.slug + ' ' + toggleId,
						onClick: toggle.onToggle
					},
						el(components.ColorIndicator, { colorValue: value }),
						el('code', {}, value)
					);
				},
				renderContent: function () {
					return el('div', { className: 'dark-palette-color-popover' },
						el(components.ColorPalette, {
							colors: paletteGroups(),
							value: value,
							clearable: false,
							enableAlpha: false,
							headingLevel: 3,
							onChange: function (colour) {
								var next = normalise(colour);
								if (next) {
									setValue(row, next);
								}
							}
						})
					);
				}
			}));
		};

		// The native input stays in the form (it is what gets saved) but is
		// replaced visually by the editor-style picker.
		row.input.hidden = true;
		if (row.code) {
			row.code.hidden = true;
		}
		row.render();
	}

	function setValue(row, value) {
		row.input.value = value;
		row.input.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function renderAll() {
		rows.forEach(function (row) {
			if (row.render) {
				row.render();
			}
		});
	}

	function initialise() {
		var preview = document.getElementById('dark-palette-live-preview');
		var card = preview ? preview.querySelector('.dark-palette-live-preview__card') : null;

		document.querySelectorAll('.dark-palette-colors input[type="color"]').forEach(function (input) {
			var slug = input.id.replace('dark-palette-dark-', '');
			var cell = input.parentNode;
			var label = document.getElementById('dark-palette-label-' + slug);
			var row = {
				slug: slug,
				input: input,
				label: label ? label.textContent.trim() : slug,
				code: cell.querySelector(':scope > code'),
				mount: cell.querySelector('.dark-palette-color-control'),
				reset: cell.querySelector('.dark-palette-use-suggestion'),
				render: null
			};
			rows.push(row);

			function update() {
				if (card) {
					card.style.setProperty('--dp-' + slug, input.value);
					var swatch = preview.querySelector('[data-preview-colour="' + slug + '"]');
					if (swatch) {
						swatch.style.setProperty('--dp-preview-colour', input.value);
					}
				}
				if (row.code) {
					row.code.textContent = input.value;
				}
				if (row.reset) {
					row.reset.disabled = input.value.toLowerCase() === row.reset.dataset.colour.toLowerCase();
				}
			}

			if (row.reset) {
				row.reset.addEventListener('click', function () {
					setValue(row, row.reset.dataset.colour);
				});
			}

			input.addEventListener('input', function () {
				update();
				renderAll(); // Refresh every picker so the "dark counterpart" swatches stay current.
			});
			update();
		});

		rows.forEach(mountPicker);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initialise);
	} else {
		initialise();
	}
})(window.wp);
