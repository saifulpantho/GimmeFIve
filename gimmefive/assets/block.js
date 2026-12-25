(function (blocks, element, blockEditor, components, serverSideRender, i18n) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;
	var TextControl = components.TextControl;
	var ToggleControl = components.ToggleControl;

	blocks.registerBlockType('gimmefive/google-reviews', {
		title: __('Google Reviews (GimmeFive)', 'gimmefive'),
		description: __('Display verified Google reviews cached locally in WordPress.', 'gimmefive'),
		icon: 'star-filled',
		category: 'widgets',
		supports: {
			html: false
		},
		attributes: {
			layout: { type: 'string', default: '' },
			min_rating: { type: 'number', default: 1 },
			limit: { type: 'number', default: 6 },
			keyword: { type: 'string', default: '' },
			columns: { type: 'number', default: 0 },
			theme: { type: 'string', default: '' },
			sort: { type: 'string', default: 'newest' },
			load_more: { type: 'boolean', default: false },
			show_avatars: { type: 'string', default: '' },
			show_header: { type: 'string', default: '' },
			excerpt_limit: { type: 'string', default: '' },
			dates: { type: 'string', default: '' },
			extra_class: { type: 'string', default: '' },
			markup: { type: 'string', default: '' },
			hide_empty: { type: 'string', default: '' },
			min_length: { type: 'string', default: '' },
			pinned_first: { type: 'string', default: '' },
			dots: { type: 'string', default: '' },
			breakdown: { type: 'string', default: '' },
			bar_align: { type: 'string', default: '' },
			maps_link: { type: 'string', default: '' },
			highlight: { type: 'string', default: '' }
		},

		edit: function (props) {
			var attrs = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();
			var showLoadMore = attrs.layout !== 'carousel' && attrs.layout !== 'badge' && attrs.sort !== 'random';
			// Choices for options that can follow the Design tab, be switched on, or be switched off.
			var inheritOptions = [
				{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
				{ label: __('Yes', 'gimmefive'), value: '1' },
				{ label: __('No', 'gimmefive'), value: '0' }
			];

			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Reviews Settings', 'gimmefive'), initialOpen: true },
						el(SelectControl, {
							label: __('Layout', 'gimmefive'),
							value: attrs.layout,
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
								{ label: __('Grid', 'gimmefive'), value: 'grid' },
								{ label: __('Carousel (CSS Scroll Snap)', 'gimmefive'), value: 'carousel' },
								{ label: __('List', 'gimmefive'), value: 'list' },
								{ label: __('Compact Rating Badge', 'gimmefive'), value: 'badge' }
							],
							onChange: function (v) { setAttributes({ layout: v }); }
						}),
						attrs.layout !== 'badge' && el(SelectControl, {
							label: __('Columns', 'gimmefive'),
							value: String(attrs.columns || 0),
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '0' },
								{ label: '1', value: '1' },
								{ label: '2', value: '2' },
								{ label: '3', value: '3' },
								{ label: '4', value: '4' }
							],
							onChange: function (v) { setAttributes({ columns: parseInt(v, 10) || 0 }); }
						}),
						el(SelectControl, {
							label: __('Minimum Rating', 'gimmefive'),
							value: String(attrs.min_rating),
							options: [
								{ label: __('All (1+ Stars)', 'gimmefive'), value: '1' },
								{ label: __('3+ Stars', 'gimmefive'), value: '3' },
								{ label: __('4+ Stars', 'gimmefive'), value: '4' },
								{ label: __('5 Stars Only', 'gimmefive'), value: '5' }
							],
							onChange: function (v) { setAttributes({ min_rating: parseInt(v, 10) || 1 }); }
						}),
						el(SelectControl, {
							label: __('Sort Order', 'gimmefive'),
							value: attrs.sort || 'newest',
							options: [
								{ label: __('Newest First', 'gimmefive'), value: 'newest' },
								{ label: __('Highest Rated', 'gimmefive'), value: 'highest' },
								{ label: __('Random', 'gimmefive'), value: 'random' }
							],
							onChange: function (v) { setAttributes({ sort: v }); }
						}),
						el(RangeControl, {
							label: __('Max Reviews', 'gimmefive'),
							value: attrs.limit,
							min: 1,
							max: 50,
							onChange: function (v) { setAttributes({ limit: v }); }
						}),
						showLoadMore && el(ToggleControl, {
							label: __('Enable Load More Button', 'gimmefive'),
							help: __('Adds an AJAX Load More button for Grid & List layouts.', 'gimmefive'),
							checked: !!attrs.load_more,
							onChange: function (v) { setAttributes({ load_more: !!v }); }
						}),
						el(TextControl, {
							label: __('Keyword Filter', 'gimmefive'),
							value: attrs.keyword,
							placeholder: __('e.g. friendly, fast', 'gimmefive'),
							onChange: function (v) { setAttributes({ keyword: v }); }
						}),
						el(SelectControl, {
							label: __('Theme', 'gimmefive'),
							value: attrs.theme,
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
								{ label: __('Light', 'gimmefive'), value: 'light' },
								{ label: __('Dark', 'gimmefive'), value: 'dark' },
								{ label: __('Auto (follows the visitor\'s device)', 'gimmefive'), value: 'auto' }
							],
							onChange: function (v) { setAttributes({ theme: v }); }
						}),
						el(SelectControl, {
							label: __('Show Reviewer Avatars', 'gimmefive'),
							value: attrs.show_avatars,
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
								{ label: __('Show', 'gimmefive'), value: '1' },
								{ label: __('Hide', 'gimmefive'), value: '0' }
							],
							onChange: function (v) { setAttributes({ show_avatars: v }); }
						}),
						el(SelectControl, {
							label: __('Show Summary Header', 'gimmefive'),
							value: attrs.show_header,
							options: [
								{ label: __('Use Global Design Default (Show)', 'gimmefive'), value: '' },
								{ label: __('Show', 'gimmefive'), value: '1' },
								{ label: __('Hide', 'gimmefive'), value: '0' }
							],
							onChange: function (v) { setAttributes({ show_header: v }); }
						}),
						el(TextControl, {
							label: __('Excerpt Length (0 = Full)', 'gimmefive'),
							value: attrs.excerpt_limit,
							placeholder: __('Leave blank for Global Default', 'gimmefive'),
							onChange: function (v) { setAttributes({ excerpt_limit: v.replace(/[^0-9]/g, '') }); }
						}),
						// Review date style for this block only.
						el(SelectControl, {
							label: __('Review Dates', 'gimmefive'),
							value: attrs.dates || '',
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
								{ label: __('Like Google (2 months ago)', 'gimmefive'), value: 'google' },
								{ label: __('Exact date', 'gimmefive'), value: 'exact' },
								{ label: __('Hide dates', 'gimmefive'), value: 'hide' }
							],
							onChange: function (v) { setAttributes({ dates: v }); }
						}),
						// Styled output or bare HTML with no plugin CSS.
						el(SelectControl, {
							label: __('Markup', 'gimmefive'),
							value: attrs.markup || '',
							options: [
								{ label: __('Styled (plugin CSS)', 'gimmefive'), value: '' },
								{ label: __('Bare HTML (no plugin CSS)', 'gimmefive'), value: 'bare' }
							],
							help: __('Bare HTML keeps the gf-* class names but loads no plugin styles.', 'gimmefive'),
							onChange: function (v) { setAttributes({ markup: v }); }
						}),
						// Review filters, pinning and carousel dots; the first option follows the Design tab.
						el(SelectControl, {
							label: __('Hide reviews with no text', 'gimmefive'),
							value: attrs.hide_empty || '',
							options: inheritOptions,
							onChange: function (v) { setAttributes({ hide_empty: v }); }
						}),
						el(TextControl, {
							label: __('Hide reviews shorter than (characters)', 'gimmefive'),
							value: attrs.min_length || '',
							placeholder: __('Leave blank for Global Default', 'gimmefive'),
							onChange: function (v) { setAttributes({ min_length: v.replace(/[^0-9]/g, '') }); }
						}),
						el(SelectControl, {
							label: __('Show pinned reviews first', 'gimmefive'),
							value: attrs.pinned_first || '',
							options: inheritOptions,
							onChange: function (v) { setAttributes({ pinned_first: v }); }
						}),
						attrs.layout === 'carousel' && el(SelectControl, {
							label: __('Carousel dots and counter', 'gimmefive'),
							value: attrs.dots || '',
							options: inheritOptions,
							onChange: function (v) { setAttributes({ dots: v }); }
						}),
						// Rating breakdown bars under the summary bar; the first option follows the Design tab.
						attrs.layout !== 'badge' && el(SelectControl, {
							label: __('Rating breakdown bars', 'gimmefive'),
							value: attrs.breakdown || '',
							options: inheritOptions,
							onChange: function (v) { setAttributes({ breakdown: v }); }
						}),
						// Rating box alignment; the first option follows the Design tab.
						attrs.layout !== 'badge' && el(SelectControl, {
							label: __('Rating box alignment', 'gimmefive'),
							value: attrs.bar_align || '',
							options: [
								{ label: __('Use Global Design Default', 'gimmefive'), value: '' },
								{ label: __('Text left, button right', 'gimmefive'), value: 'split' },
								{ label: __('All centered', 'gimmefive'), value: 'center' }
							],
							onChange: function (v) { setAttributes({ bar_align: v }); }
						}),
						// "View on Google Maps" link under the reviews; the first option follows the Design tab.
						el(SelectControl, {
							label: __('Show "View on Google Maps"', 'gimmefive'),
							value: attrs.maps_link || '',
							options: inheritOptions,
							onChange: function (v) { setAttributes({ maps_link: v }); }
						}),
						// Mark the keyword inside the review text when a keyword filter is set.
						attrs.keyword && el(ToggleControl, {
							label: __('Highlight the keyword in reviews', 'gimmefive'),
							checked: attrs.highlight === '1',
							onChange: function (v) { setAttributes({ highlight: v ? '1' : '' }); }
						}),
						// Extra CSS class names so this block can be styled from the Custom CSS box.
						el(TextControl, {
							label: __('Extra CSS Class', 'gimmefive'),
							value: attrs.extra_class || '',
							help: __('Optional. Lets you style this block from the Custom CSS box.', 'gimmefive'),
							onChange: function (v) { setAttributes({ extra_class: v }); }
						})
					)
				),
				el(
					'div',
					blockProps,
					el(serverSideRender, {
						block: 'gimmefive/google-reviews',
						attributes: attrs
					})
				)
			);
		},

		save: function () {
			return null;
		}
	});
})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
);
