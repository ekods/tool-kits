<?php
if (!defined('ABSPATH')) { exit; }

/** Plain share links after the main content of the post types selected in General > Share Buttons. */
function tk_share_init(): void {
    if (!tk_share_selected_post_types()) { return; }
    add_action('wp_enqueue_scripts', 'tk_share_enqueue');
    // After wpautop (10) and shortcodes (11), so neither rewrites the markup.
    add_filter('the_content', 'tk_share_append', 20);
}

/** Post types whose entries have a public page. */
function tk_share_post_types(): array {
    $types = get_post_types(array('public' => true), 'objects');
    unset($types['attachment']);
    return array_filter($types, 'is_post_type_viewable');
}

function tk_share_selected_post_types(): array {
    $saved = tk_get_option('share_post_types', array());
    return is_array($saved) ? $saved : array();
}

function tk_share_enqueue(): void {
    if (is_singular(tk_share_selected_post_types())) {
        wp_enqueue_style('tk-share-buttons', TK_URL . 'assets/share-buttons.css', array(), tk_asset_version('assets/share-buttons.css'));
        wp_enqueue_script('tk-share-buttons', TK_URL . 'assets/share-buttons.js', array(), tk_asset_version('assets/share-buttons.js'), true);
    }
}

function tk_share_append($content) {
    // Themes also run the_content for excerpts, related posts and footer pages. Only the viewed entry gets buttons.
    if (!is_singular(tk_share_selected_post_types()) || !in_the_loop() || get_the_ID() !== get_queried_object_id()
        || is_embed() || post_password_required() || doing_filter('get_the_excerpt')) {
        return $content;
    }
    return $content . tk_share_html(get_permalink(), html_entity_decode(wp_strip_all_tags(get_the_title()), ENT_QUOTES, 'UTF-8'));
}

function tk_share_html(string $url, string $title): string {
    $u = rawurlencode($url);
    $t = rawurlencode($title);
    // Keys are WordPress core social icon names.
    $links = array(
        'whatsapp' => array('WhatsApp', 'https://wa.me/?text=' . $t . '%20' . $u),
        'facebook' => array('Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u),
        'x'        => array('X', 'https://x.com/intent/post?text=' . $t . '&url=' . $u),
        'linkedin' => array('LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u),
        'telegram' => array('Telegram', 'https://t.me/share/url?url=' . $u . '&text=' . $t),
        'mail'     => array('Email', 'mailto:?subject=' . $t . '&body=' . $u),
    );
    $items = '';
    foreach ($links as $service => $link) {
        $icon = function_exists('block_core_social_link_get_icon') ? block_core_social_link_get_icon($service) : '';
        $target = $service === 'mail' ? '' : ' target="_blank" rel="nofollow noopener noreferrer"';
        $items .= '<li><a class="tk-share-' . $service . '" href="' . esc_url($link[1]) . '" title="' . esc_attr($link[0]) . '" aria-label="' . esc_attr($link[0]) . '"' . $target . '>' . $icon . '</a></li>';
    }
    $label = __('Share', 'tool-kits');
    return '<nav class="tk-share" aria-label="' . esc_attr($label) . '"><span class="tk-share-label">' . esc_html($label) . '</span><ul>' . $items . '</ul></nav>';
}
