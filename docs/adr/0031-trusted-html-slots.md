---
status: accepted
---

# Trusted HTML slots are output as is; the host sanitizes them

The comments component (#93) needs markup that WordPress generates: the comment form, the reply link, pagination links and the filtered comment body. The form can't be rebuilt from props, because anti-spam and CAPTCHA plugins hook into core's `comment_form()`. The `html` field type (ADR 0030) can't carry it either: its allowlist removes the form entirely, strips the `data-*` attributes `comment-reply.js` needs, and unwraps `blockquote` and `code`.

## Decisions

- **A trusted HTML slot is a prop echoed without escaping or sanitizing.** The slots are `comment.content`, `comment.reply_link`, `comments.pagination` and `comments.form`. This is an exception to ADR 0014's sanitize-on-output boundary, and the host takes over that responsibility.
- **The host must pass only HTML it generated or sanitized.** Comment bodies are written by strangers, so this matters most for `content`: pass the output of WordPress's comment filters, never the stored text.
- **Slots are marked in the schema** with `"type": "string"`, `"runtime": true` and a description that says the value is trusted HTML. They are not `html` fields, which promise sanitizing, and they are never offered as editor inputs.
- **Slots are echoed from top-level props only.** Downstream, AntiPress's translator turns `echo $content` into raw output, but turns `echo $item['content']` inside a loop into escaped output. A list whose items carry trusted HTML therefore delegates each item to a child component (ADR 0010).

## Considered Options

- **Widen the `html` allowlist**: rejected. Forms, inputs and arbitrary plugin markup would have to be allowed for every `html` field.
- **Rebuild the form from props**: rejected. It breaks plugins that add fields or scripts to the form.

## Consequences

A host that passes unfiltered comment text creates a stored XSS hole, and nothing here will catch it. New slots should be rare: use `html` or `leantext` for anything a person authors in an editor.
