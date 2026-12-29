<?php
/**
 * Comment Component
 *
 * A single reader comment. Usually rendered by the comments component, which
 * owns the list item and the thread indentation.
 *
 * Props:
 * @var string $id         Unique comment id; the root element becomes comment-{id}
 * @var string $author     Comment author's name
 * @var string $author_url Link for the author's name
 * @var string $avatar     Avatar image URL
 * @var string $date       Display-ready date
 * @var string $permalink  Link to this comment
 * @var string $content    Comment body: trusted HTML, sanitized by the host (ADR 0031)
 * @var string $reply_link Reply link: trusted HTML, sanitized by the host (ADR 0031)
 * @var string $palette    Color scheme: inherit|default|base|primary|secondary
 */

// Extract props with defaults
$id         = $props['id'] ?? '';
$author     = $props['author'] ?? '';
$author_url = $props['author_url'] ?? '';
$avatar     = $props['avatar'] ?? '';
$date       = $props['date'] ?? '';
$permalink  = $props['permalink'] ?? '';
$content    = $props['content'] ?? '';
$reply_link = $props['reply_link'] ?? '';
$palette    = $props['palette'] ?? 'inherit';

// Build palette attribute (skip if 'inherit' - let it inherit from parent)
$palette_attr = (!empty($palette) && $palette !== 'inherit')
    ? ' data-palette="' . attr_escape($palette) . '"'
    : '';
?>

<article class="anti-comment"<?php if (!empty($id)) : ?> id="comment-<?php echo attr_escape((string) $id); ?>"<?php endif; ?><?php echo $palette_attr; ?><?php echo !empty($editable) ? ' ' . $editable : ''; ?>>
    <header class="anti-comment__header">
        <?php if (!empty($avatar)) : ?>
            <img class="anti-comment__avatar" src="<?php echo url_escape($avatar); ?>" alt="" loading="lazy">
        <?php endif; ?>
        <div class="anti-comment__meta">
            <?php if (!empty($author_url)) : ?>
                <a class="anti-comment__author" href="<?php echo url_escape($author_url); ?>" rel="external nofollow ugc"><?php echo html_escape($author); ?></a>
            <?php else : ?>
                <span class="anti-comment__author"><?php echo html_escape($author); ?></span>
            <?php endif; ?>
            <?php if (!empty($permalink)) : ?>
                <a class="anti-comment__date" href="<?php echo url_escape($permalink); ?>"><?php echo html_escape($date); ?></a>
            <?php else : ?>
                <span class="anti-comment__date"><?php echo html_escape($date); ?></span>
            <?php endif; ?>
        </div>
    </header>
    <div class="anti-comment__content"><?php echo $content; ?></div>
    <?php if (!empty($reply_link)) : ?>
        <div class="anti-comment__reply"><?php echo $reply_link; ?></div>
    <?php endif; ?>
</article>
