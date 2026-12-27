<?php
if (!defined('ABSPATH')) { exit; }

/** Convert visible page content locally. Never dereference links or embedded media. */
function tk_geo_markdown_document(string $html): string {
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    try {
        if (!$doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) { return ''; }
    } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    $xpath = new DOMXPath($doc);
    $title = trim((string) $xpath->evaluate('string(//title[1])'));
    $remove = '//script|//style|//template|//noscript|//iframe|//svg|//form|//input|//button|//textarea|//select|//nav|//footer[not(.//section[contains(@class,"tk-geo-faq")])]|//aside|//dialog|//*[@hidden or @aria-hidden="true"]';
    foreach ($xpath->query($remove) as $node) { $node->parentNode->removeChild($node); }
    $root = $xpath->query('//main|//*[@role="main"]')->item(0) ?: $doc->getElementsByTagName('body')->item(0);
    if (!$root) { return ''; }
    $text = tk_geo_markdown_node($root);
    foreach ($xpath->query('//section[contains(concat(" ",normalize-space(@class)," ")," tk-geo-faq ")]') as $faq) {
        if (strpos($faq->getNodePath(), $root->getNodePath() . '/') !== 0) { $text .= tk_geo_markdown_node($faq); }
    }
    $text = trim((string) preg_replace(array('/[ \t]+\n/', '/\n{3,}/'), array("\n", "\n\n"), $text));
    if ($text === '') { return ''; }
    if (!preg_match('/^# /m', $text) && $title !== '') { $text = '# ' . tk_geo_markdown_text($title) . "\n\n" . $text; }
    return $text . "\n";
}

function tk_geo_markdown_text(string $text): string {
    $text = (string) preg_replace('/\s+/u', ' ', $text);
    return strtr($text, array('\\' => '\\\\', '[' => '\\[', ']' => '\\]', '*' => '\\*', '<' => '&lt;', '>' => '&gt;', chr(96) => '\\' . chr(96)));
}

function tk_geo_markdown_node(DOMNode $node): string {
    if ($node->nodeType === XML_TEXT_NODE) { return tk_geo_markdown_text($node->nodeValue); }
    if (!($node instanceof DOMElement)) { return ''; }
    $tag = strtolower($node->nodeName);
    if (preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\b/i', $node->getAttribute('style'))) { return ''; }
    if ($tag === 'br') { return "\n"; }
    if ($tag === 'img') { return tk_geo_markdown_text($node->getAttribute('alt')); }
    if ($tag === 'pre') { return "\n\n    " . str_replace("\n", "\n    ", rtrim($node->textContent)) . "\n\n"; }
    $value = '';
    foreach ($node->childNodes as $child) { $value .= tk_geo_markdown_node($child); }
    $trimmed = trim($value);
    if ($trimmed === '') { return $value === '' ? '' : ' '; }
    if (preg_match('/^h([1-6])$/', $tag, $match)) { return "\n\n" . str_repeat('#', (int) $match[1]) . ' ' . $trimmed . "\n\n"; }
    if ($tag === 'summary') { return "\n\n### " . $trimmed . "\n\n"; }
    if ($tag === 'li') { return "\n" . ($node->parentNode->nodeName === 'ol' ? '1. ' : '- ') . $trimmed; }
    if ($tag === 'blockquote') { return "\n\n> " . str_replace("\n", "\n> ", $trimmed) . "\n\n"; }
    if ($tag === 'strong' || $tag === 'b') { return '**' . $trimmed . '**'; }
    if ($tag === 'em' || $tag === 'i') { return '*' . $trimmed . '*'; }
    if ($tag === 'td' || $tag === 'th') { return $trimmed . ' | '; }
    if ($tag === 'a') {
        $href = trim($node->getAttribute('href'));
        if ($href !== '' && !preg_match('~[\x00-\x20<>\\\\]|^(?!https?://)[a-z][a-z0-9+.-]*:~i', $href)) {
            return '[' . $trimmed . '](' . str_replace(array('(', ')'), array('%28', '%29'), $href) . ')';
        }
    }
    if (in_array($tag, array('div', 'article', 'section', 'details', 'tr', 'p', 'ol', 'ul', 'figure'), true)) {
        return "\n\n" . $trimmed . "\n\n";
    }
    return $value;
}
