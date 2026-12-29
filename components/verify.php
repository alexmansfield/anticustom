<?php
/**
 * Component Verification Script
 *
 * Renders every component with default/test props and checks for errors.
 * Run: php components/verify.php
 */

require_once __DIR__ . '/render.php';
anti_components_dir(__DIR__);

$passed = 0;
$failed = 0;
$errors = [];

/**
 * Verify a component renders correctly.
 */
function verify(string $name, array $props, string $expected_class): string
{
    ob_start();
    $error = null;

    set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$error) {
        $error = "{$errstr} in {$errfile}:{$errline}";
    });

    try {
        anti_component($name, $props);
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }

    restore_error_handler();
    $output = ob_get_clean();

    if ($error) {
        return "ERROR: {$error}";
    }

    if (empty(trim($output))) {
        return "ERROR: Empty output";
    }

    if (strpos($output, $expected_class) === false) {
        return "ERROR: Expected class '{$expected_class}' not found in output";
    }

    return 'OK';
}

// ─────────────────────────────────────────────────
// Test: Button
// ─────────────────────────────────────────────────
$result = verify('button', ['text' => 'Test Button', 'url' => '#'], 'anti-button');
echo "button .......... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "button: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Intro
// ─────────────────────────────────────────────────
$result = verify('intro', ['title' => 'Hello World', 'size' => 'm'], 'anti-intro');
echo "intro ........... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "intro: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Badge (renders with base class)
// ─────────────────────────────────────────────────
$result = verify('badge', ['text' => 'Active', 'variant' => 'success'], 'anti-badge');
echo "badge ........... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "badge: {$result}"; }

$result = verify('badge', ['text' => 'Active', 'variant' => 'success'], 'data-intent="success"');
echo "badge/variant ... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "badge/variant: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Hero (with children)
// ─────────────────────────────────────────────────
$result = verify('hero', [
    'alignment' => 'center',
    'size' => 'lg',
    'children' => [
        ['type' => 'intro', 'props' => ['title' => 'Hero Title', 'size' => 'l']],
        ['type' => 'button', 'props' => ['text' => 'Get Started', 'url' => '#']],
    ],
], 'anti-hero');
echo "hero ............ {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "hero: {$result}"; }

// Verify hero composition — children should render inside
ob_start();
anti_component('hero', [
    'children' => [
        ['type' => 'intro', 'props' => ['title' => 'Composition Test']],
        ['type' => 'button', 'props' => ['text' => 'CTA Button', 'url' => '#']],
    ],
]);
$hero_html = ob_get_clean();

$composition_ok = strpos($hero_html, 'anti-intro') !== false && strpos($hero_html, 'anti-button') !== false;
$comp_result = $composition_ok ? 'OK' : 'ERROR: Child components not found in hero output';
echo "hero/compose .... {$comp_result}\n";
if ($composition_ok) $passed++; else { $failed++; $errors[] = "hero/compose: {$comp_result}"; }

// ─────────────────────────────────────────────────
// Test: Table (with data and badge delegation)
// ─────────────────────────────────────────────────
$result = verify('table', [
    'columns' => [
        ['key' => 'name', 'label' => 'Name'],
        ['key' => 'email', 'label' => 'Email'],
        [
            'label' => 'Status',
            'component' => [
                'name' => 'badge',
                'props' => ['text' => '{status}', 'variant' => '{variant}'],
            ],
        ],
    ],
    'data' => [
        ['id' => 1, 'name' => 'Alice', 'email' => 'alice@test.com', 'status' => 'Active', 'variant' => 'success'],
        ['id' => 2, 'name' => 'Bob', 'email' => 'bob@test.com', 'status' => 'Inactive', 'variant' => 'neutral'],
    ],
], 'anti-table');
echo "table ........... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "table: {$result}"; }

// Verify table delegation — badge should render inside table cells
ob_start();
anti_component('table', [
    'columns' => [
        ['label' => 'Status', 'component' => ['name' => 'badge', 'props' => ['text' => '{status}']]],
    ],
    'data' => [
        ['id' => 1, 'status' => 'Active'],
    ],
]);
$table_html = ob_get_clean();

$delegation_ok = strpos($table_html, 'anti-badge') !== false;
$del_result = $delegation_ok ? 'OK' : 'ERROR: Badge not found in table cell output';
echo "table/delegate .. {$del_result}\n";
if ($delegation_ok) $passed++; else { $failed++; $errors[] = "table/delegate: {$del_result}"; }

// Test empty state
$result = verify('table', [
    'columns' => [['key' => 'name', 'label' => 'Name']],
    'data' => [],
    'empty_title' => 'Nothing here',
], 'anti-table__empty');
echo "table/empty ..... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "table/empty: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Code Block
// ─────────────────────────────────────────────────
$result = verify('code-block', [
    'code' => '<?php echo "Hello"; ?>',
    'language' => 'php',
    'title' => 'Example',
], 'anti-code-block');
echo "code-block ...... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "code-block: {$result}"; }

// Verify code is HTML-escaped
ob_start();
anti_component('code-block', ['code' => '<script>alert("xss")</script>']);
$code_html = ob_get_clean();

$escaped_ok = strpos($code_html, '<script>') === false && strpos($code_html, '&lt;script&gt;') !== false;
$esc_result = $escaped_ok ? 'OK' : 'ERROR: Code content not properly escaped';
echo "code-block/esc .. {$esc_result}\n";
if ($escaped_ok) $passed++; else { $failed++; $errors[] = "code-block/esc: {$esc_result}"; }

// Test line numbers
$result = verify('code-block', [
    'code' => "line 1\nline 2\nline 3",
    'line_numbers' => true,
], 'anti-code-block--has-line-numbers');
echo "code-block/lines  {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "code-block/lines: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Input
// ─────────────────────────────────────────────────
$result = verify('input', ['label' => 'Full Name', 'name' => 'full_name', 'type' => 'text'], 'anti-input');
echo "input ........... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "input: {$result}"; }

// Test error state
$result = verify('input', ['label' => 'Email', 'name' => 'email', 'error_text' => 'Invalid email'], 'anti-input--error');
echo "input/error ..... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "input/error: {$result}"; }

// Test required
ob_start();
anti_component('input', ['label' => 'Required Field', 'name' => 'req', 'required' => true]);
$input_html = ob_get_clean();
$req_ok = strpos($input_html, 'aria-required="true"') !== false && strpos($input_html, 'anti-input__required') !== false;
$req_result = $req_ok ? 'OK' : 'ERROR: Required attributes not found';
echo "input/required .. {$req_result}\n";
if ($req_ok) $passed++; else { $failed++; $errors[] = "input/required: {$req_result}"; }

// ─────────────────────────────────────────────────
// Test: Textarea
// ─────────────────────────────────────────────────
$result = verify('textarea', ['label' => 'Message', 'name' => 'message', 'rows' => 4], 'anti-textarea');
echo "textarea ........ {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "textarea: {$result}"; }

$result = verify('textarea', ['label' => 'Bio', 'name' => 'bio', 'error_text' => 'Too short'], 'anti-textarea--error');
echo "textarea/error .. {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "textarea/error: {$result}"; }

// ─────────────────────────────────────────────────
// Test: Select (all display modes)
// ─────────────────────────────────────────────────
$select_options = [
    ['value' => 'a', 'label' => 'Option A'],
    ['value' => 'b', 'label' => 'Option B'],
    ['value' => 'c', 'label' => 'Option C'],
];

$result = verify('select', ['display' => 'dropdown', 'label' => 'Pick one', 'name' => 'choice', 'options' => $select_options], 'anti-select--dropdown');
echo "select/dropdown . {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "select/dropdown: {$result}"; }

$result = verify('select', ['display' => 'radio', 'label' => 'Pick one', 'name' => 'choice_r', 'options' => $select_options], 'anti-select--radio');
echo "select/radio .... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "select/radio: {$result}"; }

$result = verify('select', ['display' => 'checkbox', 'label' => 'Pick many', 'name' => 'choice_c', 'options' => $select_options], 'anti-select--checkbox');
echo "select/checkbox . {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "select/checkbox: {$result}"; }

$result = verify('select', ['display' => 'button-group', 'label' => 'Pick one', 'name' => 'choice_bg', 'options' => $select_options, 'value' => 'b'], 'anti-select--button-group');
echo "select/btngroup . {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "select/btngroup: {$result}"; }

// Verify radio uses fieldset/legend
ob_start();
anti_component('select', ['display' => 'radio', 'label' => 'Group', 'name' => 'grp', 'options' => $select_options]);
$radio_html = ob_get_clean();
$fieldset_ok = strpos($radio_html, '<fieldset') !== false && strpos($radio_html, '<legend') !== false;
$fs_result = $fieldset_ok ? 'OK' : 'ERROR: Fieldset/legend not found in radio mode';
echo "select/fieldset . {$fs_result}\n";
if ($fieldset_ok) $passed++; else { $failed++; $errors[] = "select/fieldset: {$fs_result}"; }

// ─────────────────────────────────────────────────
// Test: Boolean (both display modes)
// ─────────────────────────────────────────────────
$result = verify('boolean', ['display' => 'checkbox', 'label' => 'Agree', 'name' => 'agree'], 'anti-boolean--checkbox');
echo "boolean/check ... {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "boolean/check: {$result}"; }

$result = verify('boolean', ['display' => 'switch', 'label' => 'Notifications', 'name' => 'notify'], 'anti-boolean--switch');
echo "boolean/switch .. {$result}\n";
if ($result === 'OK') $passed++; else { $failed++; $errors[] = "boolean/switch: {$result}"; }

// Verify hidden native checkbox exists
ob_start();
anti_component('boolean', ['display' => 'switch', 'label' => 'Test', 'name' => 'test_bool']);
$bool_html = ob_get_clean();
$native_ok = strpos($bool_html, 'type="checkbox"') !== false && strpos($bool_html, 'anti-boolean__control') !== false;
$nat_result = $native_ok ? 'OK' : 'ERROR: Hidden native checkbox not found';
echo "boolean/native .. {$nat_result}\n";
if ($native_ok) $passed++; else { $failed++; $errors[] = "boolean/native: {$nat_result}"; }

// ─────────────────────────────────────────────────
// Test: Heading level (ADR 0028)
// ─────────────────────────────────────────────────
// `level` sets the tag of the post-promotion heading element (h1–h6 or p),
// composing with eyebrow-promotion; `p` keeps the heading styling but leaves
// the outline; out-of-range values clamp to the component default.

/** Render a component to an HTML string. */
function render_html(string $name, array $props): string
{
    ob_start();
    anti_component($name, $props);
    return ob_get_clean();
}

/** Record a boolean assertion in the shared pass/fail tally. */
function check(string $label, bool $ok): void
{
    global $passed, $failed, $errors;
    echo str_pad("{$label} ", 20, '.') . ' ' . ($ok ? 'OK' : 'FAIL') . "\n";
    if ($ok) { $passed++; } else { $failed++; $errors[] = "{$label}: assertion failed"; }
}

// Intro — no eyebrow: title carries the level; default is h2.
$h = render_html('intro', ['title' => 'Default Level']);
check('intro/level-default', strpos($h, '<h2 class="anti-intro__title"') !== false);

// Intro — no eyebrow, level=h1: title promotes to h1, no stray h2 heading.
$h = render_html('intro', ['title' => 'Page Title', 'level' => 'h1']);
check('intro/level-h1', strpos($h, '<h1 class="anti-intro__title"') !== false
    && strpos($h, '<h2') === false);

// Intro — eyebrow present: eyebrow is the heading (takes level), title demotes to <p>.
$h = render_html('intro', ['eyebrow' => 'Label', 'title' => 'Body', 'level' => 'h1']);
check('intro/level-eyebrow', strpos($h, '<h1 class="anti-intro__eyebrow"') !== false
    && strpos($h, '<p class="anti-intro__title"') !== false);

// Intro — level=p: title styled as heading but out of the outline (no h-tag heading).
$h = render_html('intro', ['title' => 'Rank Without Level', 'level' => 'p']);
check('intro/level-p', strpos($h, '<p class="anti-intro__title"') !== false
    && !preg_match('/<h[1-6]/', $h));

// Intro — out-of-range level clamps to the h2 default (no injection).
$h = render_html('intro', ['title' => 'Guarded', 'level' => 'script']);
check('intro/level-clamp', strpos($h, '<h2 class="anti-intro__title"') !== false
    && strpos($h, '<script') === false);

// Card — default is h3; level overrides the title tag.
$h = render_html('card', ['title' => 'Card Default']);
check('card/level-default', strpos($h, '<h3 class="anti-card__title"') !== false);

$h = render_html('card', ['title' => 'Promoted', 'level' => 'h2']);
check('card/level-h2', strpos($h, '<h2 class="anti-card__title"') !== false);

$h = render_html('card', ['title' => 'Styled p', 'level' => 'p']);
check('card/level-p', strpos($h, '<p class="anti-card__title"') !== false
    && !preg_match('/<h[1-6]/', $h));

// Hero — mirrors intro promotion; title takes the level when no eyebrow.
$h = render_html('hero', ['title' => 'Hero Title', 'level' => 'h1']);
check('hero/level-h1', strpos($h, '<h1 class="anti-intro__title"') !== false);

// Hero — eyebrow present: eyebrow takes the level, title demotes to <p>.
$h = render_html('hero', ['eyebrow' => 'Kicker', 'title' => 'Hero Body', 'level' => 'h1']);
check('hero/level-eyebrow', strpos($h, '<h1 class="anti-intro__eyebrow"') !== false
    && strpos($h, '<p class="anti-intro__title"') !== false);

// ─────────────────────────────────────────────────
// Test: Comment & Comments (trusted HTML slots: ADR 0031)
// ─────────────────────────────────────────────────
$comment = [
    'id' => 7,
    'author' => 'Ann <script>',
    'date' => 'May 1',
    'content' => '<p>Hi</p><blockquote>Quote</blockquote>',
    'reply_link' => '<a class="comment-reply-link" data-commentid="7" href="#respond">Reply</a>',
];
$form = '<div id="respond" class="comment-respond"><form class="comment-form"></form></div>';

$h = render_html('comment', $comment);
check('comment/id', strpos($h, 'id="comment-7"') !== false);
check('comment/escape', strpos($h, 'Ann &lt;script&gt;') !== false && strpos($h, '<script') === false);
check('comment/trusted', strpos($h, $comment['content']) !== false && strpos($h, $comment['reply_link']) !== false);

check('comment/plain', strpos($h, '<article class="anti-comment" id') !== false && strpos($h, 'moderation') === false);

$h = render_html('comment', ['pending' => true, 'avatar' => 'https://a.test/a.png'] + $comment);
check('comment/pending', strpos($h, 'anti-comment--pending') !== false
    && strpos($h, '>Your comment is awaiting moderation.</p>') !== false);
check('comment/avatar', strpos($h, 'width="40" height="40"') !== false);
$h = render_html('comments', ['comments' => [['pending' => true, 'moderation_text' => 'En attente <b>'] + $comment, ['by_post_author' => true] + $comment]]);
check('comments/pending', substr_count($h, '>En attente &lt;b&gt;</p>') === 1);
check('comments/author', substr_count($h, 'anti-comment--by-post-author') === 1);

foreach (['javascript:alert(1)', ' JavaScript:alert(1)', "java\tscript:alert(1)", 'data:text/html,x'] as $i => $bad) {
    $h = render_html('comment', ['author_url' => $bad] + $comment);
    check("comment/bad-url-{$i}", strpos($h, 'href="" rel=') !== false && stripos($h, 'alert(1)') === false);
}
$urls = ['https://a.test/?a=1&b=2' => 'https://a.test/?a=1&amp;b=2', '/path' => '/path', '#x' => '#x', '//a.test' => '//a.test', 'mailto:a@b.test' => 'mailto:a@b.test'];
check('url/safe', array_map('url_escape', array_keys($urls)) === array_values($urls));

$h = render_html('comments', [
    'comments' => [$comment, ['id' => 8, 'depth' => '3; color: red'] + $comment],
    'heading' => '2 comments',
    'level' => 'h3',
    'closed_text' => 'Comments are closed.',
    'pagination' => '<a class="page-numbers" href="#">2</a>',
    'form' => $form,
]);
check('comments/delegate', substr_count($h, '<article class="anti-comment"') === 2);
check('comments/depth', strpos($h, '--anti-comments-depth: 1"') !== false
    && strpos($h, '--anti-comments-depth: 3"') !== false);
check('comments/heading', strpos($h, '<h3 class="anti-comments__heading">2 comments</h3>') !== false);
check('comments/slots', strpos($h, $form) !== false && strpos($h, 'page-numbers') !== false
    && strpos($h, 'Comments are closed.') !== false);

check('comments/empty', trim(render_html('comments', ['heading' => '0 comments', 'closed_text' => 'Closed'])) === '');

$h = render_html('comments', ['heading' => '0 comments', 'form' => $form]);
check('comments/form-only', strpos($h, $form) !== false && strpos($h, '<ol') === false
    && strpos($h, '0 comments') === false);

// ─────────────────────────────────────────────────
// Summary
// ─────────────────────────────────────────────────
echo "\n" . str_repeat('─', 40) . "\n";
echo "Passed: {$passed}  Failed: {$failed}\n";

if (!empty($errors)) {
    echo "\nFailures:\n";
    foreach ($errors as $err) {
        echo "  - {$err}\n";
    }
}

exit($failed > 0 ? 1 : 0);
