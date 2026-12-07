const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const filters = {};
let selected = 'core/image', owner = 'core/image', open = false, received, listener;
const frame = { contentWindow: {} };
const el = (type, props, ...children) => ({type, props: {...props, ...(children.length ? {children} : {})}});
const wp = {
  hooks: {addFilter: (name, key, fn) => { filters[name] = fn; }},
  element: {createElement: el, Fragment: 'Fragment', useState: () => [open, v => { open = v; }], useRef: () => ({current: frame}), useEffect: fn => { fn(); }},
  blockEditor: {useBlockEditContext: () => ({name: owner})},
  data: {useSelect: fn => fn(() => ({getSelectedBlock: () => ({name: selected})}))},
  components: {Modal: 'Modal', Button: 'Button', MenuItem: 'MenuItem'},
  i18n: {__: s => s}
};
const window = {wp, location: {origin: 'https://example.test'}, addEventListener: (type, fn) => { listener = fn; }, removeEventListener: () => {}};
const file = path.resolve(__dirname, '../../admin/assets/js/gmedia-image-source.js');
if (!fs.existsSync(file)) { console.error('Image block source integration is missing'); process.exit(1); }
vm.runInNewContext(fs.readFileSync(file, 'utf8'), {window, URL, gmedia_image_source: {url: 'https://example.test/wp-admin/media-upload.php'}});
for (const name of ['editor.MediaReplaceFlow', 'editor.MediaPlaceholder']) {
  assert.equal(typeof filters[name], 'function');
  const Wrapped = filters[name]('Original');
  const props = {allowedTypes:['image'], onSelect: media => { received = media; }, children:'existing'};
  owner = 'core/cover';
  assert.equal(Wrapped(props).type, 'Original');
  owner = 'core/image';
  const tree = Wrapped(props);
  assert.equal(tree.type, 'Fragment');
}
// core/image's custom placeholder renders content and ignores added children.
const Placeholder = filters['editor.MediaPlaceholder']('Original');
const custom = Placeholder({onSelect() {}, placeholder: content => el('custom', null, content)}).props.children[0].props;
function hasLabel(node, label) {
  if (node === label) { return true; }
  if (Array.isArray(node)) { return node.some(child => hasLabel(child, label)); }
  return !!node && typeof node === 'object' && hasLabel(node.props?.children, label);
}
assert(hasLabel(custom.placeholder('core upload controls'), 'Gmedia Library'), 'Custom Image placeholder must expose the Gmedia picker');
assert(hasLabel(custom.placeholder('core upload controls'), 'core upload controls'), 'Keep the core upload controls');
const standard = Placeholder({onSelect() {}, children: 'existing controls'}).props.children[0].props;
assert(hasLabel(standard.children, 'Gmedia Library'));
assert(hasLabel(standard.children, 'existing controls'));
assert.equal(Placeholder({onSelect() {}, multiple: true}).type, 'Original');
assert.equal(Placeholder({onSelect() {}, disableMediaButtons: true}).type, 'Original');

const Wrapped = filters['editor.MediaReplaceFlow']('Original');
let tree = Wrapped({allowedTypes:['image'], onSelect: media => { received = media; }, children: () => 'existing'});
let closed = false;
const menu = tree.props.children[0].props.children({onClose: () => {closed = true;}});
menu.props.children[1].props.onClick();
assert.equal(open, true);
assert.equal(closed, true);
tree = Wrapped({allowedTypes:['image'], onSelect: media => { received = media; }});
assert.equal(tree.props.children[1].type, 'Modal');
const message = {type: 'gmedia-image-selected', media:{url:'https://example.test/image.jpg', alt:'Example', id:99}};
listener({origin:'https://untrusted.test', source:frame.contentWindow, data:message});
assert.equal(received, undefined);
listener({origin:window.location.origin, source:{}, data:message});
assert.equal(received, undefined);
listener({origin:window.location.origin, source:frame.contentWindow, data:message});
assert.equal(received.url, 'https://example.test/image.jpg');
assert.equal(received.id, undefined, 'Gmedia ID must not become a WordPress attachment ID');
assert.equal(open, false);
open = true;
tree = Wrapped({onSelect: media => { received = media; }});
const closeMessage = {type: 'gmedia-picker-close'};
listener({origin:'https://untrusted.test', source:frame.contentWindow, data:closeMessage});
assert.equal(open, true);
listener({origin:window.location.origin, source:{}, data:closeMessage});
assert.equal(open, true);
listener({origin:window.location.origin, source:frame.contentWindow, data:{type:'unrelated'}});
assert.equal(open, true);
listener({origin:window.location.origin, source:frame.contentWindow, data:closeMessage});
assert.equal(open, false, 'Escape message from the picker must close the modal');
console.log('Image source menu, selection and message boundaries passed.');
