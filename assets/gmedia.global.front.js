/**
 * gmedia Globals
 * @var GmediaGallery
 */
var ajaxurl = GmediaGallery.ajaxurl;

// Older gallery modules send these events without the page nonce.
jQuery.ajaxPrefilter(function(options) {
    if (!GmediaGallery.nonce || options.crossDomain || options.type.toUpperCase() !== 'POST' ||
        typeof options.data !== 'string' || !/^application\/x-www-form-urlencoded\b/i.test(options.contentType)) {
        return;
    }

    var data = new URLSearchParams(options.data);
    if (data.get('action') !== 'gmedia_module_interaction' || data.has('nonce') || data.has('_ajax_nonce')) {
        return;
    }

    var page = window.location;
    var endpoint = new URL(GmediaGallery.ajaxurl, page.href);
    if (endpoint.origin === page.origin && new URL(options.url, page.href).href === endpoint.href) {
        options.data += '&nonce=' + encodeURIComponent(GmediaGallery.nonce);
    }
});

jQuery(function($) {
    $('style.gmedia_assets_style_import').appendTo('head');
    $('style.gmedia_module_style_import').appendTo('head');

    $('script.gm_script2html').each(function(){
        var html = $(this).html();
        $(this).replaceWith(html);
    });

    setTimeout(function(){
        $('a[download]').off('click');
    }, 50);
});
