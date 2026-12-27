<?php
// Turns the text of the editor into simple, safe HTML. Everything that is not listed here disappears.
declare(strict_types=1);

const HEADINGS = ['h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];
const INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em'];
const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'form', 'button', 'input', 'textarea', 'select', 'title', 'meta', 'link'];
const BLOCKS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'table', 'img', 'section', 'article', 'figure', 'hr', 'pre'];

function clean_html(string $html): string
{
    $doc = new DOMDocument();
    $before = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($before);
    $body = $doc->getElementsByTagName('body')->item(0);
    return $body ? implode("\n", clean_blocks($body)) : '';
}

function has_blocks(DOMNode $node): bool
{
    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMElement && (in_array($child->nodeName, BLOCKS, true) || has_blocks($child))) return true;
    }
    return false;
}

/** @return string[] */
function clean_blocks(DOMNode $node): array
{
    $out = [];
    $line = '';
    $flush = function () use (&$out, &$line) {
        if (!is_empty_html($line)) $out[] = '<p>' . trim_breaks($line) . '</p>';
        $line = '';
    };
    foreach ($node->childNodes as $child) {
        $name = $child->nodeName;
        if ($child instanceof DOMElement && in_array($name, DROP, true)) continue;
        if (!$child instanceof DOMElement || (!in_array($name, BLOCKS, true) && !has_blocks($child))) {
            $line .= clean_inline($child);
            continue;
        }
        $flush();
        if ($name === 'img') {
            if ($image = clean_image($child)) $out[] = $image;
        } elseif (isset(HEADINGS[$name])) {
            $text = clean_children($child);
            if (!is_empty_html($text)) $out[] = '<' . HEADINGS[$name] . '>' . trim_breaks($text) . '</' . HEADINGS[$name] . '>';
        } elseif ($name === 'ul' || $name === 'ol') {
            $items = '';
            foreach ($child->childNodes as $item) {
                $text = $item instanceof DOMElement ? clean_children($item) : '';
                if (!is_empty_html($text)) $items .= '<li>' . trim_breaks($text) . '</li>';
            }
            if ($items) $out[] = "<$name>$items</$name>";
        } elseif ($name === 'blockquote') {
            $text = implode('', array_filter(clean_blocks($child), fn($b) => str_starts_with($b, '<p>')));
            if ($text) $out[] = "<blockquote>$text</blockquote>";
        } elseif ($name === 'table') {
            $rows = '';
            foreach ($child->getElementsByTagName('tr') as $row) {
                $cells = '';
                foreach ($row->childNodes as $cell) {
                    if (in_array($cell->nodeName, ['td', 'th'], true)) $cells .= "<$cell->nodeName>" . trim_breaks(clean_children($cell)) . "</$cell->nodeName>";
                }
                if ($cells) $rows .= "<tr>$cells</tr>";
            }
            if ($rows) $out[] = "<table><tbody>$rows</tbody></table>";
        } else {
            array_push($out, ...clean_blocks($child));
        }
    }
    $flush();
    return $out;
}

function clean_children(DOMNode $node): string
{
    $text = '';
    foreach ($node->childNodes as $child) {
        // Paragraphs inside a list item or cell stay on lines of their own
        if ($text !== '' && in_array($child->nodeName, ['p', 'div', 'li', 'ul', 'ol'], true)) $text .= '<br>';
        $text .= clean_inline($child);
    }
    return $text;
}

function clean_inline(DOMNode $node): string
{
    if ($node instanceof DOMText) return htmlspecialchars(str_replace("\u{a0}", ' ', $node->data), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!$node instanceof DOMElement || in_array($node->nodeName, DROP, true)) return '';
    if ($node->nodeName === 'br') return '<br>';
    $text = clean_children($node);
    if (trim(strip_tags($text)) === '') return $text;
    if ($tag = INLINE[$node->nodeName] ?? null) return "<$tag>$text</$tag>";
    if ($node->nodeName === 'a' && ($href = safe_link($node->getAttribute('href')))) return '<a href="' . h($href) . '">' . $text . '</a>';
    return $text;
}

function safe_link(string $href): ?string
{
    $href = trim($href);
    if (preg_match('/^www\.[a-z0-9]/i', $href)) $href = "https://$href";
    return preg_match('~^(https?://[^\s/]|mailto:[^\s]|tel:[+\d]|/(?!/)|#)~i', $href) && !preg_match('/[\x00-\x20<>"\\\\]/', $href) ? $href : null;
}

/** Only photos from the photo library, see article_photos() for how they appear on the website. */
function clean_image(DOMElement $image): ?string
{
    if (!preg_match('~^/media/([a-z0-9-]+)-\d+\.webp$~', parse_url($image->getAttribute('src'), PHP_URL_PATH) ?: '', $m)) return null;
    $photo = q('SELECT * FROM eit_photos WHERE name = ?', [$m[1]])->fetch();
    if (!$photo) return null;
    $widths = explode(',', $photo['widths']);
    return '<img src="/media/' . $m[1] . '-' . ($widths[1] ?? $widths[0]) . '.webp" alt="' . h(mb_substr($image->getAttribute('alt') ?: $photo['alt'], 0, 200)) . '">';
}

function is_empty_html(string $html): bool
{
    return trim(strip_tags($html)) === '';
}

function trim_breaks(string $html): string
{
    return trim(preg_replace('~^(\s|<br>)+|(\s|<br>)+$~', '', $html));
}
