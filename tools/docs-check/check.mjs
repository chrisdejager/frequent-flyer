// Parses every ```mermaid block in the given Markdown files with Mermaid's own
// parser, so a diagram that would not render on GitHub fails the gate.
//
//   node check.mjs <file.md>...
//
//   exit 0: every block parses
//   exit 1: one line per broken block: "FAIL docs/x.md:13 <parser message>"
//   exit 2: the check is not checking: the deliberately broken probe was not
//           reported, no files were given, a file could not be read, or the
//           files hold no Mermaid blocks at all
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

// Mermaid sanitises labels with DOMPurify, which needs a DOM: set one up
// before Mermaid is loaded.
const { window } = new JSDOM('');
globalThis.window = window;
globalThis.document = window.document;
const { default: mermaid } = await import('mermaid');

// A deliberately broken block, as Markdown: the self-check sends it through the
// same extraction and parser as the real files, so a broken step in either
// one stops the check instead of letting it pass.
const BROKEN_PROBE = '# Probe\n\n```mermaid\nflowchart LR\n    A -->\n```\n';
const OPENING_FENCE = /^( {0,3})(`{3,}|~{3,})\s*mermaid\s*$/;

async function parseError(diagram) {
  try {
    await mermaid.parse(diagram);
    return null;
  } catch (error) {
    return error instanceof Error ? error.message : String(error);
  }
}

// Mermaid's messages span lines: a source excerpt with a caret under it, then
// what it expected. Keep the message, drop the excerpt, make it one line.
function oneLine(message) {
  const lines = message.split('\n');
  const caret = lines.findIndex((line) => /^-*\^$/.test(line));
  if (caret > 0) {
    lines.splice(caret - 1, 2);
  }
  return lines.map((line) => line.trim()).filter(Boolean).join(' ');
}

function mermaidBlocks(markdown) {
  const lines = markdown.split(/\r?\n/);
  const blocks = [];
  for (let i = 0; i < lines.length; i++) {
    const open = OPENING_FENCE.exec(lines[i]);
    if (!open) {
      continue;
    }
    const [, indent, fence] = open;
    const closing = new RegExp(`^ {0,3}${fence[0]}{${fence.length},}\\s*$`);
    const body = [];
    let j = i + 1;
    while (j < lines.length && !closing.test(lines[j])) {
      body.push(lines[j].startsWith(indent) ? lines[j].slice(indent.length) : lines[j]);
      j++;
    }
    blocks.push({ line: i + 1, text: body.join('\n'), closed: j < lines.length });
    i = j;
  }
  return blocks;
}

// The parser counts lines from the block's first line; report the file's line.
function fileLine(block, message) {
  const inBlock = /on line (\d+)/.exec(message);
  return inBlock ? block.line + Number(inBlock[1]) : block.line;
}

async function failuresIn(path, blocks) {
  const failures = [];
  for (const block of blocks) {
    if (!block.closed) {
      failures.push(`FAIL ${path}:${block.line} mermaid block is never closed`);
      continue;
    }
    const message = await parseError(block.text);
    if (message !== null) {
      failures.push(`FAIL ${path}:${fileLine(block, message)} ${oneLine(message)}`);
    }
  }
  return failures;
}

async function main(paths) {
  if (paths.length === 0) {
    console.error('usage: node check.mjs <file.md>...');
    return 2;
  }
  if ((await failuresIn('probe', mermaidBlocks(BROKEN_PROBE))).length !== 1) {
    console.error('SELF-CHECK FAILED: a deliberately broken Mermaid block was not reported, so this check proves nothing');
    return 2;
  }
  const failures = [];
  let checked = 0;
  for (const path of paths) {
    let blocks;
    try {
      blocks = mermaidBlocks(readFileSync(path, 'utf8'));
    } catch (error) {
      console.error(`ERROR ${path}: ${error instanceof Error ? error.message : String(error)}`);
      return 2;
    }
    checked += blocks.length;
    failures.push(...(await failuresIn(path, blocks)));
  }
  if (checked === 0) {
    console.error('found no Mermaid blocks: the check is not checking');
    return 2;
  }
  failures.forEach((failure) => console.log(failure));
  console.log(`${checked - failures.length} of ${checked} Mermaid blocks in ${paths.length} files parse`);
  return failures.length === 0 ? 0 : 1;
}

process.exitCode = await main(process.argv.slice(2));
