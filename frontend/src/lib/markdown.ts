import MarkdownIt from 'markdown-it';

// Raw HTML in content is never allowed (ADR-0004). markdown-it also refuses javascript: links.
const md = new MarkdownIt({ html: false, linkify: false, typographer: false });

const defaultLinkOpen = md.renderer.rules.link_open ?? ((tokens, idx, options, _env, self) => self.renderToken(tokens, idx, options));
md.renderer.rules.link_open = (tokens, idx, options, env, self) => {
  const href = tokens[idx].attrGet('href') ?? '';
  if (/^https?:\/\//.test(href)) tokens[idx].attrSet('rel', 'noopener noreferrer');
  return defaultLinkOpen(tokens, idx, options, env, self);
};

/** Render Markdown from the API to safe HTML. */
export const renderMarkdown = (source: string | null | undefined): string => (source ? md.render(source) : '');
