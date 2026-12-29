<?php
/**
 * Comments Component
 *
 * A comment thread with an optional heading, closed message, pagination and
 * comment form. Threading is flat: comments arrive in thread order and each is
 * indented by its depth. Each comment is delegated to the comment component.
 *
 * Renders nothing when there are neither comments nor a form.
 *
 * Props:
 * @var array  $comments    Comment items: the comment component's props plus depth (1 is top level)
 * @var string $heading     Heading above the list (e.g. "3 comments")
 * @var string $level       Heading element: h1|h2|h3|h4|h5|h6|p
 * @var string $closed_text Message shown when comments are closed
 * @var string $pagination  Pagination links: trusted HTML from the host (ADR 0031)
 * @var string $form        Comment form: trusted HTML from the host (ADR 0031)
 * @var string $palette     Color scheme: inherit|default|base|primary|secondary
 */

// Extract props with defaults
$comments    = $props['comments'] ?? [];
$heading     = $props['heading'] ?? '';
$level       = anti_heading_level($props['level'] ?? 'h2', 'h2');
$closed_text = $props['closed_text'] ?? '';
$pagination  = $props['pagination'] ?? '';
$form        = $props['form'] ?? '';
$palette     = $props['palette'] ?? 'inherit';

if (empty($comments) && empty($form)) { return; }

// Build palette attribute (skip if 'inherit' - let it inherit from parent)
$palette_attr = (!empty($palette) && $palette !== 'inherit')
    ? ' data-palette="' . attr_escape($palette) . '"'
    : '';
?>

<section class="anti-comments" id="comments"<?php echo $palette_attr; ?><?php echo !empty($editable) ? ' ' . $editable : ''; ?>>
    <?php if (!empty($comments)) : ?>
        <?php if (!empty($heading)) : ?>
            <<?php echo $level; ?> class="anti-comments__heading"><?php echo html_escape($heading); ?></<?php echo $level; ?>>
        <?php endif; ?>
        <ol class="anti-comments__list">
            <?php foreach ($comments as $comment) : ?>
                <li class="anti-comments__item" style="--anti-comments-depth: <?php echo attr_escape((string) (int) ($comment['depth'] ?? 1)); ?>">
                    <?php anti_component('comment', $comment); ?>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if (!empty($pagination)) : ?>
            <div class="anti-comments__pagination"><?php echo $pagination; ?></div>
        <?php endif; ?>
        <?php if (!empty($closed_text)) : ?>
            <p class="anti-comments__closed"><?php echo html_escape($closed_text); ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($form)) : ?>
        <div class="anti-comments__form"><?php echo $form; ?></div>
    <?php endif; ?>
</section>
