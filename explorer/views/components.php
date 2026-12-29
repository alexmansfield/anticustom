<?php
/**
 * Components View — Preview Area
 *
 * Injects component registry data for the panel (loaded via playground.js)
 * and renders the preview area that reads from Alpine.store('componentPreview').
 */

$components = scan_components(anti_components_dir());

// Discover all available style names across components
$allStyleNames = [];
foreach ($components as $cName => $cData) {
    foreach ($cData['styles'] as $sName) {
        $allStyleNames[$sName] = true;
    }
}
$allStyleNames = array_keys($allStyleNames);
sort($allStyleNames);

// Discover available palette names from token defaults (region theming, ADR 0016)
$tokensPath = dirname(__DIR__) . '/../styles/defaults.json';
$tokensData = json_decode(file_get_contents($tokensPath), true);
$paletteNames = array_keys($tokensData['color']['palettes'] ?? []);

// Active style (read from cookie, matches index.php)
$activeStyle = preg_replace('/[^a-z0-9-]/', '', $_COOKIE['antiExplorer_style'] ?? 'plato') ?: 'plato';

// Sample props for each component (initial values when selected)
$samples = [
    'badge' => [
        'text' => 'Active',
        'variant' => 'success',
    ],
    'button' => [
        'text' => 'Click Me',
        'url' => '#',
        'variant' => 'solid',
        'size' => 'm',
    ],
    'card' => [
        'title' => 'Sample Card',
        'description' => 'This card demonstrates <strong>bold</strong>, <em>italic</em>, and <span class="anti-style-highlight">highlighted</span> leantext with a call-to-action link.',
        'icon' => 'A',
        'variant' => 'elevated',
        'link_text' => 'View Details',
        'link_url' => '#',
    ],
    'code-block' => [
        'code' => "<?php\n\$tokens = json_decode(file_get_contents('defaults.json'), true);\n\$spacing = \$tokens['spacing'];\n\$anchor = \$spacing['sizes'][\$spacing['default']];\necho \"Anchor size: \" . \$anchor['value'] . \"px\";",
        'language' => 'php',
        'title' => 'Token Loading Example',
        'line_numbers' => true,
    ],
    'comment' => [
        'id' => '101',
        'author' => 'Jane Smith',
        'author_url' => '#',
        'date' => 'May 1, 2026',
        'permalink' => '#comment-101',
        'content' => '<p>A single comment, with <strong>inline marks</strong> and a quote:</p><blockquote><p>Comments arrive as HTML.</p></blockquote>',
        'reply_link' => '<a class="comment-reply-link" href="#respond">Reply</a>',
    ],
    'comments' => [
        'heading' => '4 comments',
        'comments' => [
            ['id' => '1', 'depth' => 1, 'author' => 'Jane Smith', 'author_url' => '#', 'date' => 'May 1, 2026', 'permalink' => '#comment-1', 'content' => '<p>Great article. How does threading work here?</p>', 'reply_link' => '<a class="comment-reply-link" href="#respond">Reply</a>'],
            ['id' => '2', 'depth' => 2, 'author' => 'Bob Jones', 'date' => 'May 1, 2026', 'permalink' => '#comment-2', 'content' => '<p>Each comment is indented by its depth.</p>', 'reply_link' => '<a class="comment-reply-link" href="#respond">Reply</a>'],
            ['id' => '3', 'depth' => 9, 'author' => 'Carol White', 'date' => 'May 2, 2026', 'permalink' => '#comment-3', 'content' => '<p>A very deep reply stops at the indent cap.</p>'],
            ['id' => '4', 'depth' => 1, 'author' => 'Dan Brown', 'date' => 'May 3, 2026', 'permalink' => '#comment-4', 'content' => '<p>Back at the top level.</p>', 'reply_link' => '<a class="comment-reply-link" href="#respond">Reply</a>'],
        ],
        'pagination' => '<span class="page-numbers current">1</span> <a class="page-numbers" href="#">2</a> <a class="next page-numbers" href="#">Next</a>',
        // Matches the markup of WordPress core's comment_form()
        'form' => '<div id="respond" class="comment-respond"><h3 id="reply-title" class="comment-reply-title">Leave a Reply <small><a rel="nofollow" id="cancel-comment-reply-link" href="#respond">Cancel reply</a></small></h3><form class="comment-form"><p class="comment-notes">Required fields are marked <span class="required">*</span></p><p class="comment-form-comment"><label for="comment">Comment <span class="required">*</span></label> <textarea id="comment" name="comment" cols="45" rows="8"></textarea></p><p class="comment-form-author"><label for="author">Name <span class="required">*</span></label> <input id="author" name="author" type="text" size="30"></p><p class="comment-form-email"><label for="email">Email <span class="required">*</span></label> <input id="email" name="email" type="email" size="30"></p><p class="comment-form-url"><label for="url">Website</label> <input id="url" name="url" type="url" size="30"></p><p class="comment-form-cookies-consent"><input id="wp-comment-cookies-consent" name="wp-comment-cookies-consent" type="checkbox" value="yes"> <label for="wp-comment-cookies-consent">Save my details for next time.</label></p><p class="form-submit"><input name="submit" type="submit" id="submit" class="submit" value="Post Comment"></p></form></div>',
    ],
    'container' => [
        'layout' => 'grid',
        'columns' => '3',
        'gap' => 'm',
        'children' => [
            ['type' => 'badge', 'props' => ['text' => 'Item 1', 'variant' => 'info']],
            ['type' => 'badge', 'props' => ['text' => 'Item 2', 'variant' => 'success']],
            ['type' => 'badge', 'props' => ['text' => 'Item 3', 'variant' => 'warning']],
        ],
    ],
    'faq' => [
        'question' => 'How does the token system work?',
        'answer' => 'Design tokens are stored as JSON and compiled into CSS custom properties. Components reference these variables instead of hard-coded values, so changing a token updates every component that uses it.',
        'initially_open' => 'true',
        'variant' => 'bordered',
    ],
    'hero' => [
        'alignment' => 'center',
        'size' => 'sm',
        'palette' => 'primary',
        'children' => [
            [
                'type' => 'intro',
                'props' => [
                    'title' => 'Hero Component',
                    'subtitle' => 'A prominent header section for landing pages.',
                    'align' => 'center',
                    'size' => 'm',
                ],
            ],
            [
                'type' => 'button',
                'props' => [
                    'text' => 'Primary Action',
                    'url' => '#',
                    'variant' => 'solid',
                    'palette' => 'primary',
                ],
            ],
        ],
    ],
    'intro' => [
        'eyebrow' => 'Section Eyebrow',
        'title' => 'Intro Component',
        'subtitle' => 'Used as the heading block for sections. Supports <strong>inline marks</strong> and <span class="anti-style-accent">named styles</span> — select some text to try them.',
        'align' => 'center',
        'size' => 'm',
    ],
    'section' => [
        'palette' => 'default',
        'padding_top' => 'l',
        'padding_bottom' => 'l',
        'gap' => 'm',
        'children' => [
            [
                'type' => 'intro',
                'props' => [
                    'title' => 'Section Component',
                    'subtitle' => 'The root-level wrapper. Applies a colorway and renders children with configurable spacing.',
                    'align' => 'center',
                    'size' => 's',
                ],
            ],
        ],
    ],
    'stats' => [
        'value' => '2,847',
        'label' => 'Active Users',
        'prefix' => '',
        'suffix' => '+',
        'description' => 'Growing every day',
        'variant' => 'outline',
    ],
    'table' => [
        'columns' => [
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'role', 'label' => 'Role'],
            [
                'label' => 'Status',
                'component' => [
                    'name' => 'badge',
                    'props' => ['text' => '{status}', 'variant' => '{variant}'],
                ],
            ],
        ],
        'data' => [
            ['id' => 1, 'name' => 'Alice Johnson', 'role' => 'Designer', 'status' => 'Active', 'variant' => 'success'],
            ['id' => 2, 'name' => 'Bob Smith', 'role' => 'Developer', 'status' => 'Away', 'variant' => 'warning'],
            ['id' => 3, 'name' => 'Carol White', 'role' => 'Manager', 'status' => 'Offline', 'variant' => 'default'],
        ],
        'row_key' => 'id',
    ],
    'testimonial' => [
        'quote' => 'The component system is incredibly flexible. Each component works standalone or composes with others seamlessly.',
        'author_name' => 'Jane Smith',
        'author_role' => 'Product Designer',
        'rating' => 5,
        'show_rating' => 'true',
        'variant' => 'default',
    ],
    'input' => [
        'type' => 'text',
        'label' => 'Full Name',
        'name' => 'full_name',
        'placeholder' => 'Enter your name',
        'helper_text' => 'As it appears on your ID',
    ],
    'textarea' => [
        'label' => 'Message',
        'name' => 'message',
        'placeholder' => 'Type your message...',
        'rows' => 4,
    ],
    'select' => [
        'display' => 'dropdown',
        'label' => 'Country',
        'name' => 'country',
        'placeholder' => 'Select a country',
        'options' => [
            ['value' => 'us', 'label' => 'United States'],
            ['value' => 'gb', 'label' => 'United Kingdom'],
            ['value' => 'ca', 'label' => 'Canada'],
            ['value' => 'au', 'label' => 'Australia'],
        ],
    ],
    'boolean' => [
        'display' => 'checkbox',
        'label' => 'I agree to the terms and conditions',
        'name' => 'agree_terms',
    ],
];

// Build component registry for JS
$componentData = [];
foreach ($components as $name => $comp) {
    $schema = $comp['schema'];
    $hasChildren = isset($schema['children']);

    // Attach PHP-resolved features to formatted fields: resolution (field
    // options → fields/defaults.json → floor) lives solely in
    // anti_field_features(); the client consumes the result, never re-derives
    $fields = $schema['fields'] ?? [];
    foreach ($fields as &$field) {
        if (($field['type'] ?? '') === 'leantext') {
            $field['features'] = anti_field_features($field);
        }
    }
    unset($field);

    $componentData[$name] = [
        'label'       => $comp['label'],
        'category'    => $schema['category'] ?? 'other',
        'fields'      => $fields,
        'hasChildren' => $hasChildren,
        'sampleProps' => $samples[$name] ?? [],
        'styles'      => $comp['styles'],
        'interface'   => $schema['interface'] ?? [],
    ];
}

// Sort by display order: layout -> content -> interactive -> data-display
$categoryOrder = ['layout' => 0, 'content' => 1, 'interactive' => 2, 'data-display' => 3, 'form' => 4, 'other' => 5];
uksort($componentData, function ($a, $b) use ($componentData, $categoryOrder) {
    $catA = $categoryOrder[$componentData[$a]['category']] ?? 99;
    $catB = $categoryOrder[$componentData[$b]['category']] ?? 99;
    return $catA - $catB ?: strcmp($a, $b);
});
// Pre-render the initially selected component (read from cookie, fall back to first)
$preRenderName = $_COOKIE['antiExplorer_selectedComponent'] ?? null;
if (!$preRenderName || !isset($componentData[$preRenderName])) {
    $preRenderName = array_key_first($componentData);
}

$preRenderDefaults = get_default_props($components[$preRenderName]['schema']);
$preRenderProps = array_merge($preRenderDefaults, $samples[$preRenderName] ?? []);

ob_start();
anti_component($preRenderName, $preRenderProps);
$preRenderHtml = ob_get_clean();

$preRenderStylesDir = $components[$preRenderName]['path'] . '/styles';
$preRenderCss = '';
$preRenderCssFiles = [];
if (file_exists($preRenderStylesDir . '/_base.css')) {
    $baseContent = file_get_contents($preRenderStylesDir . '/_base.css');
    $preRenderCss .= $baseContent . "\n";
    $preRenderCssFiles['_base.css'] = $baseContent;
}
$preRenderStyleFile = $preRenderStylesDir . '/' . $activeStyle . '.css';
if (file_exists($preRenderStyleFile)) {
    $styleContent = file_get_contents($preRenderStyleFile);
    $preRenderCss .= $styleContent;
    $preRenderCssFiles[$activeStyle . '.css'] = $styleContent;
}
$preRenderActiveCssFile = isset($preRenderCssFiles[$activeStyle . '.css'])
    ? $activeStyle . '.css'
    : (isset($preRenderCssFiles['_base.css']) ? '_base.css' : null);

$preRenderTemplateFile = $components[$preRenderName]['path'] . '/templates/' . $preRenderName . '.php';
$preRenderPhp = file_exists($preRenderTemplateFile) ? file_get_contents($preRenderTemplateFile) : '';
?>

<script>
window.__antiComponents = <?php echo json_encode($componentData, JSON_UNESCAPED_UNICODE); ?>;
window.__antiInitialPreview = {
    component: <?php echo json_encode($preRenderName); ?>,
    componentName: <?php echo json_encode($componentData[$preRenderName]['label']); ?>,
    html: <?php echo json_encode($preRenderHtml); ?>,
    php: <?php echo json_encode($preRenderPhp); ?>,
    css: <?php echo json_encode($preRenderCss); ?>,
    cssFiles: <?php echo json_encode($preRenderCssFiles, JSON_UNESCAPED_UNICODE); ?>,
    activeCssFile: <?php echo json_encode($preRenderActiveCssFile); ?>,
    style: <?php echo json_encode($activeStyle); ?>
};
window.__antiStyles = <?php echo json_encode($allStyleNames); ?>;
window.__antiActiveStyle = <?php echo json_encode($activeStyle); ?>;
window.__antiPalettes = <?php echo json_encode($paletteNames); ?>;
window.__antiFieldStyles = <?php echo json_encode(anti_field_registry()['styles'], JSON_UNESCAPED_UNICODE); ?>;
// Merge user-created palettes from localStorage so the selector is complete on first render
try {
    var _saved = JSON.parse(localStorage.getItem('antiExplorer_data') || '{}');
    var _stored = Object.keys((_saved.color || {}).palettes || {});
    for (var i = 0; i < _stored.length; i++) {
        if (window.__antiPalettes.indexOf(_stored[i]) === -1) {
            window.__antiPalettes.push(_stored[i]);
        }
    }
} catch(e) {}
</script>

<!-- Preview area: reads from Alpine.store('componentPreview') set by playground.js -->
<div class="anti-playground__preview" x-data>
    <div class="anti-playground__preview-header"
         x-show="$store.componentPreview.componentName">
        <span class="anti-playground__preview-title"
              x-text="$store.componentPreview.componentName + ' Preview'"></span>
        <div class="anti-playground__source-toggles">
            <button class="anti-playground__source-toggle"
                    :class="{ 'is-active': !$store.componentPreview.sourceView }"
                    @click="$store.componentPreview.sourceView = null">
                Preview
            </button>
            <button class="anti-playground__source-toggle"
                    :class="{ 'is-active': $store.componentPreview.sourceView === 'php' }"
                    @click="$store.componentPreview.toggleSource('php')">
                PHP
            </button>
            <button class="anti-playground__source-toggle"
                    :class="{ 'is-active': $store.componentPreview.sourceView === 'css' }"
                    @click="$store.componentPreview.toggleSource('css')">
                CSS
            </button>
        </div>
    </div>

    <div class="anti-playground__style-notice"
         x-show="$store.componentPreview.componentName && !$store.componentPreview.sourceView && !$store.componentPreview.styleAvailable"
         x-cloak>
        <span x-text="'No ' + $store.componentPreview.activeStyle.charAt(0).toUpperCase() + $store.componentPreview.activeStyle.slice(1) + ' style for ' + $store.componentPreview.componentName + ' \u2014 showing base styles only'"></span>
    </div>

    <template x-if="!$store.componentPreview.componentName">
        <div class="anti-playground__empty">Select a component to preview</div>
    </template>

    <template x-if="$store.componentPreview.componentName && !$store.componentPreview.sourceView">
        <div class="anti-playground__render"
             :data-palette="$store.componentPreview.previewPalette || false">
            <div x-show="$store.componentPreview.loading" class="anti-playground__loading"></div>
            <div x-html="$store.componentPreview.html"></div>
        </div>
    </template>

    <template x-if="$store.componentPreview.componentName && $store.componentPreview.sourceView === 'php'">
        <pre class="anti-playground__source" x-text="$store.componentPreview.php"></pre>
    </template>

    <template x-if="$store.componentPreview.componentName && $store.componentPreview.sourceView === 'css'">
        <div class="anti-playground__css-view">
            <div class="anti-playground__css-tabs">
                <template x-for="fileName in $store.componentPreview.cssFileNames" :key="fileName">
                    <button class="anti-playground__css-tab"
                            :class="{ 'is-active': $store.componentPreview.activeCssFile === fileName }"
                            @click="$store.componentPreview.activeCssFile = fileName"
                            x-text="fileName"></button>
                </template>
            </div>
            <pre class="anti-playground__source"
                 x-text="$store.componentPreview.activeCssContent"></pre>
        </div>
    </template>
</div>
