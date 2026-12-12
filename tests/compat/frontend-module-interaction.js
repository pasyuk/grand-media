const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const page = new URL('https://example.test/wordpress/gallery/');
const ajaxurl = 'https://example.test/wordpress/wp-admin/admin-ajax.php';
const gallery = {ajaxurl, nonce: 'test-page-nonce'};
const jQuery = () => {};
let prefilter;
jQuery.ajaxPrefilter = callback => { prefilter = callback; };

const file = path.resolve(__dirname, '../../assets/gmedia.global.front.js');
vm.runInNewContext(fs.readFileSync(file, 'utf8'), {
    jQuery, GmediaGallery: gallery, URL, URLSearchParams, window: {location: page}
});

function outgoing(data, options = {}) {
    const request = {
        type: 'post', url: ajaxurl, crossDomain: false,
        contentType: 'application/x-www-form-urlencoded; charset=UTF-8',
        data, ...options
    };
    if (prefilter) {
        prefilter(request);
    }
    return request.data;
}

const interaction = 'action=gmedia_module_interaction';
for (const payload of [
    'hit=15',
    'hit=15&vote=1',
    'hit=15&like=1',
    'rate%5Buip%5D=listener&rate%5Bgmid%5D=15&rate%5Brate%5D=4'
]) {
    const request = `${interaction}&${payload}`;
    assert.equal(outgoing(request), `${request}&nonce=test-page-nonce`, payload);
}

const view = `${interaction}&hit=15`;
assert.equal(outgoing(view, {url: '/wordpress/wp-admin/admin-ajax.php'}), `${view}&nonce=test-page-nonce`);
for (const field of ['nonce=existing', '_ajax_nonce=existing']) {
    assert.equal(outgoing(`${view}&${field}`), `${view}&${field}`);
}
assert.equal(outgoing(view, {type: 'GET'}), view);
assert.equal(outgoing(view, {url: '/unrelated'}), view);
assert.equal(outgoing(view, {url: 'https://elsewhere.test/wordpress/wp-admin/admin-ajax.php', crossDomain: true}), view);
assert.equal(outgoing(view, {contentType: 'application/json'}), view);
assert.equal(outgoing('action=gmedia_save_waveform&hit=15'), 'action=gmedia_save_waveform&hit=15');
gallery.ajaxurl = 'https://elsewhere.test/wp-admin/admin-ajax.php';
assert.equal(outgoing(view, {url: gallery.ajaxurl}), view);
gallery.ajaxurl = ajaxurl;
gallery.nonce = '';
assert.equal(outgoing(view), view);

console.log('Legacy module requests preserve payloads and send the page nonce only for same-origin Gmedia interactions.');
