// Opens share forms (data-tk-popup) in a small centred window. Other links, a blocked popup or no JavaScript: new tab.
document.addEventListener('click', function (event) {
    var link = event.target.closest ? event.target.closest('.tk-share a[data-tk-popup]') : null;
    if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
    var width = Math.min(600, screen.availWidth);
    var height = Math.min(600, screen.availHeight);
    var left = Math.max(0, Math.round(window.screenX + (window.outerWidth - width) / 2));
    var top = Math.max(0, Math.round(window.screenY + (window.outerHeight - height) / 2));
    var popup = window.open(link.href, '_blank', 'popup=yes,width=' + width + ',height=' + height + ',left=' + left + ',top=' + top);
    if (popup) {
        popup.opener = null;
        event.preventDefault();
    }
});
