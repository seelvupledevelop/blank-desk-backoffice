/* Blank Desk Grid Elements: editor block bdg/grid. */
(function (wp) {
  'use strict';
  if (!wp || !wp.blocks || !wp.element) return;

  var el = wp.element.createElement;
  var registerBlockType = wp.blocks.registerBlockType;
  var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps ? wp.blockEditor.useBlockProps : function () { return {}; };
  var SelectControl = wp.components.SelectControl;
  var TextControl = wp.components.TextControl;
  var ServerSideRender = wp.serverSideRender;
  var grids = Array.isArray(window.bdgGrids) ? window.bdgGrids : [];

  function gridOptions(current) {
    var list = grids.map(function (g) {
      return { label: g.title + ' (' + g.key + ')', value: g.key };
    });
    if (current && !list.some(function (o) { return o.value === current; })) {
      list.unshift({ label: current, value: current });
    }
    return list;
  }

  registerBlockType('bdg/grid', {
    title: 'Grid Elements',
    icon: 'grid-view',
    category: 'widgets',
    attributes: {
      key: { type: 'string', default: 'front' }
    },
    edit: function (props) {
      var key = props.attributes.key || '';
      var shortcode = '[bd_grid key="' + key + '"]';
      var preview = null;
      if (key && ServerSideRender) {
        preview = el(ServerSideRender, {
          block: 'bdg/grid',
          attributes: { key: key }
        });
      } else {
        preview = el('p', {}, 'Choose a grid to show it here.');
      }
      return el(
        'div',
        useBlockProps(),
        el(SelectControl, {
          label: 'Grid',
          value: key,
          options: gridOptions(key),
          onChange: function (value) {
            props.setAttributes({ key: value });
          }
        }),
        el(TextControl, {
          label: 'Shortcode',
          value: shortcode,
          readOnly: true,
          help: 'Paste this in a Shortcode block to place the same grid.'
        }),
        preview
      );
    },
    save: function () {
      return null;
    }
  });
})(window.wp);
