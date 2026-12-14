/**
 * The editor side of the blocks. Plain JavaScript, no build step.
 *
 * Every block is dynamic: save() writes nothing, and the canvas asks the
 * server for the real HTML with ServerSideRender. So the canvas, the preview
 * and the live page show the same thing.
 */
( function ( blocks, element, components, blockEditor, i18n, serverSideRender ) {
	'use strict';

	var el = element.createElement;
	var Fragment = element.Fragment;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;
	var TextControl = components.TextControl;
	var TextareaControl = components.TextareaControl;
	var ToggleControl = components.ToggleControl;
	var Placeholder = components.Placeholder;

	var LOOKS = [
		{ value: 'default', label: __( 'Desk default', 'change-blocks' ) },
		{ value: 'traditional', label: __( 'Traditional', 'change-blocks' ) },
		{ value: 'light', label: __( 'Light', 'change-blocks' ) },
		{ value: 'dark', label: __( 'Dark', 'change-blocks' ) }
	];

	var ORDERS = [
		{ value: 'newest', label: __( 'Newest first', 'change-blocks' ) },
		{ value: 'oldest', label: __( 'Oldest first', 'change-blocks' ) }
	];

	var MARKET_KINDS = [
		{ value: 'all', label: __( 'Shares, coins and currencies', 'change-blocks' ) },
		{ value: 'stocks', label: __( 'Shares only', 'change-blocks' ) },
		{ value: 'crypto', label: __( 'Coins only', 'change-blocks' ) },
		{ value: 'fx', label: __( 'Currency pairs only', 'change-blocks' ) }
	];

	var SPEEDS = [
		{ value: 'slow', label: __( 'Slow', 'change-blocks' ) },
		{ value: 'normal', label: __( 'Normal', 'change-blocks' ) },
		{ value: 'fast', label: __( 'Fast', 'change-blocks' ) }
	];

	var MODES = [
		{ value: 'arrows', label: __( 'Arrows above the rail', 'change-blocks' ) },
		{ value: 'side', label: __( 'Large arrows at each side, on a timer', 'change-blocks' ) },
		{ value: 'auto', label: __( 'A slow drift, stops on hover', 'change-blocks' ) },
		{ value: 'plain', label: __( 'A rail the reader steers', 'change-blocks' ) }
	];

	/**
	 * The look panel.
	 */
	function lookPanel( props ) {
		return el(
			PanelBody,
			{ title: __( 'Look', 'change-blocks' ), initialOpen: true },
			el( SelectControl, {
				label: __( 'Look', 'change-blocks' ),
				value: props.attributes.look,
				options: LOOKS,
				onChange: function ( value ) {
					props.setAttributes( { look: value } );
				}
			} )
		);
	}

	/**
	 * The panel of the story query.
	 */
	function storyPanel( props ) {
		return el(
			PanelBody,
			{ title: __( 'Stories', 'change-blocks' ), initialOpen: false },
			el( RangeControl, {
				label: __( 'How many stories', 'change-blocks' ),
				value: props.attributes.count,
				min: 1,
				max: 24,
				onChange: function ( value ) {
					props.setAttributes( { count: value } );
				}
			} ),
			el( RangeControl, {
				label: __( 'Skip the first', 'change-blocks' ),
				value: props.attributes.offset,
				min: 0,
				max: 12,
				onChange: function ( value ) {
					props.setAttributes( { offset: value } );
				}
			} ),
			el( TextControl, {
				label: __( 'Category or tag slug', 'change-blocks' ),
				help: __( 'Empty means the newest stories of the site.', 'change-blocks' ),
				value: props.attributes.source,
				onChange: function ( value ) {
					props.setAttributes( { source: value } );
				}
			} ),
			el( SelectControl, {
				label: __( 'Order', 'change-blocks' ),
				value: props.attributes.order,
				options: ORDERS,
				onChange: function ( value ) {
					props.setAttributes( { order: value } );
				}
			} )
		);
	}

	/**
	 * One on and off switch.
	 */
	function toggle( props, key, label ) {
		return el( ToggleControl, {
			label: label,
			checked: !! props.attributes[ key ],
			onChange: function ( value ) {
				var change = {};
				change[ key ] = value;
				props.setAttributes( change );
			}
		} );
	}

	/**
	 * The id that a command uses to find the block.
	 */
	function idPanel( props ) {
		return el(
			PanelBody,
			{ title: __( 'Block id', 'change-blocks' ), initialOpen: false },
			el( TextControl, {
				label: __( 'Short id', 'change-blocks' ),
				help: __( 'Letters, numbers, dash. A command finds the block by this name.', 'change-blocks' ),
				value: props.attributes.cbId,
				onChange: function ( value ) {
					props.setAttributes( { cbId: value } );
				}
			} )
		);
	}

	/**
	 * The real HTML of the block, from the server.
	 */
	function preview( props, name ) {
		if ( 'function' !== typeof serverSideRender ) {
			return el( Placeholder, {
				label: __( 'Change Blocks', 'change-blocks' ),
				instructions: __( 'The preview is not ready yet.', 'change-blocks' )
			} );
		}

		return el( serverSideRender, {
			block: name,
			attributes: props.attributes
		} );
	}

	blocks.registerBlockType( 'change/blocks-grid', {
		apiVersion: 3,
		title: __( 'Article grid', 'change-blocks' ),
		description: __( 'The front page grid: picture, kicker, title, excerpt, time.', 'change-blocks' ),
		icon: 'grid-view',
		category: 'widgets',
		keywords: [ __( 'grid', 'change-blocks' ), __( 'stories', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			count: { type: 'number', default: 6 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			kicker: { type: 'boolean', default: true },
			time: { type: 'boolean', default: true },
			excerpt: { type: 'boolean', default: true },
			picture: { type: 'boolean', default: true },
			columns: { type: 'number', default: 4 },
			feature: { type: 'boolean', default: false },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Card', 'change-blocks' ), initialOpen: false },
						el( SelectControl, {
							label: __( 'Columns', 'change-blocks' ),
							value: String( props.attributes.columns ),
							options: [
								{ value: '2', label: '2' },
								{ value: '3', label: '3' },
								{ value: '4', label: '4' }
							],
							onChange: function ( value ) {
								props.setAttributes( { columns: parseInt( value, 10 ) } );
							}
						} ),
						toggle( props, 'feature', __( 'A large first card', 'change-blocks' ) ),
						toggle( props, 'picture', __( 'Picture', 'change-blocks' ) ),
						toggle( props, 'kicker', __( 'Kicker', 'change-blocks' ) ),
						toggle( props, 'excerpt', __( 'First line of the text', 'change-blocks' ) ),
						toggle( props, 'time', __( 'Time since publish', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-grid' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-headlines', {
		apiVersion: 3,
		title: __( 'Headlines, one line each', 'change-blocks' ),
		description: __( 'One line per story, with a time on the right.', 'change-blocks' ),
		icon: 'editor-ul',
		category: 'widgets',
		keywords: [ __( 'headlines', 'change-blocks' ), __( 'list', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			count: { type: 'number', default: 6 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			time: { type: 'boolean', default: true },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Line', 'change-blocks' ), initialOpen: false },
						toggle( props, 'time', __( 'Time since publish', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-headlines' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-cards', {
		apiVersion: 3,
		title: __( 'Compact cards, one row', 'change-blocks' ),
		description: __( 'A row of short cards: kicker, title, time.', 'change-blocks' ),
		icon: 'columns',
		category: 'widgets',
		keywords: [ __( 'cards', 'change-blocks' ), __( 'row', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			count: { type: 'number', default: 3 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			kicker: { type: 'boolean', default: true },
			time: { type: 'boolean', default: true },
			excerpt: { type: 'boolean', default: false },
			picture: { type: 'boolean', default: false },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Card', 'change-blocks' ), initialOpen: false },
						toggle( props, 'kicker', __( 'Kicker', 'change-blocks' ) ),
						toggle( props, 'time', __( 'Time since publish', 'change-blocks' ) ),
						toggle( props, 'excerpt', __( 'First line of the text', 'change-blocks' ) ),
						toggle( props, 'picture', __( 'Picture', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-cards' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-section-head', {
		apiVersion: 3,
		title: __( 'Section head', 'change-blocks' ),
		description: __( 'A heading and one link, as on the edition fronts.', 'change-blocks' ),
		icon: 'heading',
		category: 'widgets',
		keywords: [ __( 'section', 'change-blocks' ), __( 'heading', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			title: { type: 'string', default: '' },
			linkText: { type: 'string', default: '' },
			linkUrl: { type: 'string', default: '' },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Words', 'change-blocks' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Heading', 'change-blocks' ),
							value: props.attributes.title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'Link text', 'change-blocks' ),
							value: props.attributes.linkText,
							onChange: function ( value ) {
								props.setAttributes( { linkText: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'Link address', 'change-blocks' ),
							help: __( 'With no address, no link shows.', 'change-blocks' ),
							value: props.attributes.linkUrl,
							onChange: function ( value ) {
								props.setAttributes( { linkUrl: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-section-head' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-ticker', {
		apiVersion: 3,
		title: __( 'Ticker, one rolling line', 'change-blocks' ),
		description: __( 'One line per story, moving. It stops on hover and on focus, and it stands still with reduced motion.', 'change-blocks' ),
		icon: 'controls-repeat',
		category: 'widgets',
		keywords: [ __( 'ticker', 'change-blocks' ), __( 'rolling', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			count: { type: 'number', default: 6 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			time: { type: 'boolean', default: true },
			speed: { type: 'string', default: 'normal' },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Line', 'change-blocks' ), initialOpen: false },
						toggle( props, 'time', __( 'Time since publish', 'change-blocks' ) ),
						el( SelectControl, {
							label: __( 'Speed', 'change-blocks' ),
							value: props.attributes.speed,
							options: SPEEDS,
							onChange: function ( value ) {
								props.setAttributes( { speed: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-ticker' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-carousel', {
		apiVersion: 3,
		title: __( 'Carousel', 'change-blocks' ),
		description: __( 'One block, four modes: arrows, side arrows, a slow drift, or a plain rail.', 'change-blocks' ),
		icon: 'images-alt2',
		category: 'widgets',
		keywords: [ __( 'carousel', 'change-blocks' ), __( 'slider', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			mode: { type: 'string', default: 'arrows' },
			count: { type: 'number', default: 6 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			excerpt: { type: 'boolean', default: true },
			picture: { type: 'boolean', default: true },
			speed: { type: 'string', default: 'normal' },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Mode', 'change-blocks' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Mode', 'change-blocks' ),
							value: props.attributes.mode,
							options: MODES,
							onChange: function ( value ) {
								props.setAttributes( { mode: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Speed', 'change-blocks' ),
							value: props.attributes.speed,
							options: SPEEDS,
							onChange: function ( value ) {
								props.setAttributes( { speed: value } );
							}
						} )
					),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Card', 'change-blocks' ), initialOpen: false },
						toggle( props, 'picture', __( 'Picture', 'change-blocks' ) ),
						toggle( props, 'excerpt', __( 'First line of the text', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-carousel' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-market-ticker', {
		apiVersion: 3,
		title: __( 'Market ticker, the price tape', 'change-blocks' ),
		description: __( 'The price tape of change-market, in the look of this block.', 'change-blocks' ),
		icon: 'chart-line',
		category: 'widgets',
		keywords: [ __( 'market', 'change-blocks' ), __( 'prices', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			kind: { type: 'string', default: 'all' },
			label: { type: 'string', default: '' },
			move: { type: 'boolean', default: true },
			speed: { type: 'number', default: 45 },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Tape', 'change-blocks' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'What it shows', 'change-blocks' ),
							value: props.attributes.kind,
							options: MARKET_KINDS,
							onChange: function ( value ) {
								props.setAttributes( { kind: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'Word on the left', 'change-blocks' ),
							help: __( 'Empty means Markets.', 'change-blocks' ),
							value: props.attributes.label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							}
						} ),
						toggle( props, 'move', __( 'Moving tape', 'change-blocks' ) ),
						el( RangeControl, {
							label: __( 'One run, in seconds', 'change-blocks' ),
							value: props.attributes.speed,
							min: 15,
							max: 120,
							onChange: function ( value ) {
								props.setAttributes( { speed: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-market-ticker' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-market-quotes', {
		apiVersion: 3,
		title: __( 'Market quotes, cards or a line', 'change-blocks' ),
		description: __( 'One card per symbol, or a screener line.', 'change-blocks' ),
		icon: 'chart-bar',
		category: 'widgets',
		keywords: [ __( 'quotes', 'change-blocks' ), __( 'symbols', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			symbols: { type: 'string', default: '' },
			kind: { type: 'string', default: 'stocks' },
			layout: { type: 'string', default: 'cards' },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Quotes', 'change-blocks' ), initialOpen: true },
						el( TextControl, {
							label: __( 'Symbols', 'change-blocks' ),
							help: __( 'A comma between two symbols. Empty means the desk list.', 'change-blocks' ),
							value: props.attributes.symbols,
							onChange: function ( value ) {
								props.setAttributes( { symbols: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Kind', 'change-blocks' ),
							value: props.attributes.kind,
							options: [
								{ value: 'stocks', label: __( 'Shares', 'change-blocks' ) },
								{ value: 'crypto', label: __( 'Coins', 'change-blocks' ) }
							],
							onChange: function ( value ) {
								props.setAttributes( { kind: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Layout', 'change-blocks' ),
							value: props.attributes.layout,
							options: [
								{ value: 'cards', label: __( 'Cards', 'change-blocks' ) },
								{ value: 'table', label: __( 'One line, a table', 'change-blocks' ) }
							],
							onChange: function ( value ) {
								props.setAttributes( { layout: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-market-quotes' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-headliner', {
		apiVersion: 3,
		title: __( 'Headliner with a flag', 'change-blocks' ),
		description: __( 'A narrow rail for urgent stories: a flag, a title and a time.', 'change-blocks' ),
		icon: 'flag',
		category: 'widgets',
		keywords: [ __( 'urgent', 'change-blocks' ), __( 'breaking', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			count: { type: 'number', default: 6 },
			offset: { type: 'number', default: 0 },
			source: { type: 'string', default: 'newest' },
			order: { type: 'string', default: 'newest' },
			label: { type: 'string', default: '' },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					storyPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Flag', 'change-blocks' ), initialOpen: false },
						el( TextControl, {
							label: __( 'Flag word', 'change-blocks' ),
							help: __( 'Urgent, Breaking, Latest. Empty means Latest.', 'change-blocks' ),
							value: props.attributes.label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-headliner' )
			);
		},
		save: function () {
			return null;
		}
	} );

	var EFFECTS = [
		{ value: 'both', label: __( 'Gold gradient and the shine', 'change-blocks' ) },
		{ value: 'gradient', label: __( 'Gold gradient only', 'change-blocks' ) },
		{ value: 'shine', label: __( 'The shine only', 'change-blocks' ) },
		{ value: 'off', label: __( 'Plain ink', 'change-blocks' ) }
	];

	var TEXT_EFFECTS = [
		{ value: 'gradient', label: __( 'Gold gradient', 'change-blocks' ) },
		{ value: 'shine', label: __( 'The shine, once', 'change-blocks' ) },
		{ value: 'plain', label: __( 'Plain ink', 'change-blocks' ) }
	];

	blocks.registerBlockType( 'change/blocks-quote', {
		apiVersion: 3,
		title: __( 'Pull quote', 'change-blocks' ),
		description: __( 'A quote on a cream plate, with the gold shine.', 'change-blocks' ),
		icon: 'format-quote',
		category: 'widgets',
		keywords: [ __( 'quote', 'change-blocks' ), __( 'shine', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			text: { type: 'string', default: '' },
			cite: { type: 'string', default: '' },
			effect: { type: 'string', default: 'both' },
			fade: { type: 'boolean', default: true },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Quote', 'change-blocks' ), initialOpen: true },
						el( TextareaControl, {
							label: __( 'The words', 'change-blocks' ),
							value: props.attributes.text,
							onChange: function ( value ) {
								props.setAttributes( { text: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'Who said it', 'change-blocks' ),
							value: props.attributes.cite,
							onChange: function ( value ) {
								props.setAttributes( { cite: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Effect', 'change-blocks' ),
							value: props.attributes.effect,
							options: EFFECTS,
							onChange: function ( value ) {
								props.setAttributes( { effect: value } );
							}
						} ),
						toggle( props, 'fade', __( 'Fade in when it comes into view', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-quote' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-text', {
		apiVersion: 3,
		title: __( 'Text with gold', 'change-blocks' ),
		description: __( 'One large line, plain, in the gold gradient, or with the shine.', 'change-blocks' ),
		icon: 'editor-textcolor',
		category: 'widgets',
		keywords: [ __( 'text', 'change-blocks' ), __( 'gold', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			text: { type: 'string', default: '' },
			effect: { type: 'string', default: 'gradient' },
			fade: { type: 'boolean', default: true },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Text', 'change-blocks' ), initialOpen: true },
						el( TextareaControl, {
							label: __( 'The words', 'change-blocks' ),
							value: props.attributes.text,
							onChange: function ( value ) {
								props.setAttributes( { text: value } );
							}
						} ),
						el( SelectControl, {
							label: __( 'Effect', 'change-blocks' ),
							value: props.attributes.effect,
							options: TEXT_EFFECTS,
							onChange: function ( value ) {
								props.setAttributes( { effect: value } );
							}
						} ),
						toggle( props, 'fade', __( 'Fade in when it comes into view', 'change-blocks' ) )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-text' )
			);
		},
		save: function () {
			return null;
		}
	} );

	blocks.registerBlockType( 'change/blocks-ad', {
		apiVersion: 3,
		title: __( 'Ad plate', 'change-blocks' ),
		description: __( 'A place of change-ads, or the house plate when the place is empty.', 'change-blocks' ),
		icon: 'megaphone',
		category: 'widgets',
		keywords: [ __( 'ad', 'change-blocks' ), __( 'plate', 'change-blocks' ) ],
		attributes: {
			look: { type: 'string', default: 'default' },
			place: { type: 'string', default: 'front' },
			label: { type: 'string', default: '' },
			brand: { type: 'string', default: '' },
			title: { type: 'string', default: '' },
			body: { type: 'string', default: '' },
			cta: { type: 'string', default: '' },
			mark: { type: 'string', default: '' },
			fade: { type: 'boolean', default: true },
			cbId: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					lookPanel( props ),
					el(
						PanelBody,
						{ title: __( 'Advert', 'change-blocks' ), initialOpen: true },
						el( TextControl, {
							label: __( 'The place of change-ads', 'change-blocks' ),
							help: __( 'front, header, article, section or footer. An empty place shows the house plate.', 'change-blocks' ),
							value: props.attributes.place,
							onChange: function ( value ) {
								props.setAttributes( { place: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'The word above the plate', 'change-blocks' ),
							help: __( 'Empty means Advertisement.', 'change-blocks' ),
							value: props.attributes.label,
							onChange: function ( value ) {
								props.setAttributes( { label: value } );
							}
						} ),
						toggle( props, 'fade', __( 'Fade in when it comes into view', 'change-blocks' ) )
					),
					el(
						PanelBody,
						{ title: __( 'The house plate', 'change-blocks' ), initialOpen: false },
						el( TextControl, {
							label: __( 'The letter or mark', 'change-blocks' ),
							help: __( 'Empty means the first letter of the site name.', 'change-blocks' ),
							value: props.attributes.mark,
							onChange: function ( value ) {
								props.setAttributes( { mark: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'The small line above the title', 'change-blocks' ),
							value: props.attributes.brand,
							onChange: function ( value ) {
								props.setAttributes( { brand: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'The title', 'change-blocks' ),
							value: props.attributes.title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'The line under the title', 'change-blocks' ),
							value: props.attributes.body,
							onChange: function ( value ) {
								props.setAttributes( { body: value } );
							}
						} ),
						el( TextControl, {
							label: __( 'The small link', 'change-blocks' ),
							value: props.attributes.cta,
							onChange: function ( value ) {
								props.setAttributes( { cta: value } );
							}
						} )
					),
					idPanel( props )
				),
				preview( props, 'change/blocks-ad' )
			);
		},
		save: function () {
			return null;
		}
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.components,
	window.wp.blockEditor,
	window.wp.i18n,
	window.wp.serverSideRender
);
