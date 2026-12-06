import { test } from 'node:test';
import assert from 'node:assert/strict';
import { renderMarkdown } from '../src/lib/markdown.ts';

test('renders ordinary Markdown', () => {
  assert.match(renderMarkdown('## Title\n\nSome *text*.'), /<h2>Title<\/h2>[\s\S]*<em>text<\/em>/);
  assert.equal(renderMarkdown(null), '');
  assert.equal(renderMarkdown(''), '');
});

test('never lets raw HTML through', () => {
  const out = renderMarkdown('Hello <script>alert(1)</script> <img src=x onerror=alert(1)>');
  assert.ok(!out.includes('<script'));
  assert.ok(!out.includes('<img'));
  assert.ok(out.includes('&lt;script'));
});

test('refuses javascript links and marks external links', () => {
  assert.ok(!renderMarkdown('[bad](javascript:alert(1))').includes('href="javascript:'));
  assert.match(renderMarkdown('[ok](https://example.com)'), /rel="noopener noreferrer"/);
});
