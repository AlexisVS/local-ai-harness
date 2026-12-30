// Shows the steps sent by the harness. Every text comes from the model, a file or a site:
// it is always added as text, never as HTML.
'use strict';

const $ = (id) => document.getElementById(id);
const steps = $('steps');
const status = $('status');
const text = $('text');
const send = $('ask').querySelector('button[type=submit]');

const ACTIONS = {
  list_files: 'List the files of',
  read_file: 'Read',
  write_file: 'Write',
  delete_file: 'Delete',
  run_command: 'Run',
  search_context: 'Search in what was read:',
  web_search: 'Search the web for',
  web_fetch: 'Open a web page:',
};

let last = 0;
let action = null;
let since = 0;
let busy = true;

function element(name, className, content) {
  const node = document.createElement(name);
  if (className) node.className = className;
  if (content !== undefined) node.textContent = content;
  return node;
}

function add(className) {
  $('empty').hidden = true;
  const row = element('div', `step ${className}`);
  row.append(element('div', 'left'), element('div', 'right'));
  steps.append(row);
  return row;
}

function setBusy(value, message) {
  busy = value;
  send.disabled = value;
  $('forget').disabled = value;
  status.classList.remove('lost');
  status.textContent = message;
}

// The model writes a little Markdown: only code and bold are shown.
function answer(content) {
  const node = element('div', 'answer');
  content.split(/```[^\n]*\n([\s\S]*?)```/).forEach((part, index) => {
    if (index % 2) {
      node.append(element('pre', 'preview', part.trimEnd()));
      return;
    }
    part.split(/(`[^`\n]+`|\*\*[^*\n]+\*\*)/).forEach((piece, position) => {
      if (position % 2 === 0) node.append(piece);
      else if (piece[0] === '`') node.append(element('code', '', piece.slice(1, -1)));
      else node.append(element('strong', '', piece.slice(2, -2)));
    });
  });
  return node;
}

function preview(content) {
  const node = element('pre', 'preview');
  content.split('\n').forEach((line) => {
    node.append(element('span', { '+': 'added', '-': 'removed' }[line[0]] ?? '', line), '\n');
  });
  return node;
}

function ask(step) {
  action ??= add('action');
  action.dataset.state = 'waiting';
  const detail = action.querySelector('.left code')?.textContent;
  if (step.preview && step.preview !== detail) action.querySelector('.left').append(preview(step.preview));

  const decide = element('div', 'decide');
  const allow = element('button', 'allow', 'Allow');
  const refuse = element('button', '', 'Refuse');
  const reply = (allowed) => {
    allow.disabled = refuse.disabled = true;
    post({ type: 'decision', id: step.id, allowed }).catch(() => { allow.disabled = refuse.disabled = false; });
  };
  allow.addEventListener('click', () => reply(true));
  refuse.addEventListener('click', () => reply(false));
  decide.append(element('p', '', step.question), allow, refuse);
  action.querySelector('.right').append(decide);
  setBusy(true, 'The harness is waiting for your answer');
}

function finish(state, content, isOutput) {
  if (!action) action = add('action');
  action.dataset.state = state;
  action.querySelector('.right').append(element(isOutput ? 'pre' : 'p', '', content));
  action = null;
}

const SHOW = {
  ready: (step) => { $('project').textContent = step.project; setBusy(false, ''); },
  waiting: () => setBusy(false, ''),
  request: (step) => { action = null; add('').querySelector('.left').append(element('p', 'request', step.text)); setBusy(true, ''); },
  thinking: () => { since = Date.now(); setBusy(true, 'The model is thinking'); },
  proposed: (step) => {
    action = add('action');
    const line = element('p', '', `${ACTIONS[step.tool] ?? `Use ${step.tool}:`} `);
    line.append(element('code', '', step.detail));
    action.querySelector('.left').append(line);
  },
  approval: ask,
  decided: (step) => {
    action?.querySelector('.decide')?.remove();
    if (step.allowed) setBusy(true, 'Working');
  },
  denied: (step) => finish('refused', `Refused. ${step.reason}`),
  finished: (step) => finish('done', step.result || 'Done.', step.result.includes('\n')),
  stopped: (step) => { add('').querySelector('.left').append(element('p', 'stopped', step.reason)); },
  answer: (step) => { add('').querySelector('.left').append(answer(step.text)); },
  forgotten: () => {
    steps.querySelectorAll('.step').forEach((row) => row.remove());
    $('empty').hidden = false;
    action = null;
  },
};

async function post(message) {
  const response = await fetch('/message', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(message),
  }).catch(() => null);
  if (!response?.ok) {
    lost();
    throw new Error('The harness did not receive the message.');
  }
}

function lost() {
  status.textContent = 'The harness does not answer. If you stopped it, start it again in the terminal and open the new address.';
  status.classList.add('lost');
}

$('ask').addEventListener('submit', async (event) => {
  event.preventDefault();
  const request = text.value.trim();
  if (busy || !request) return;
  setBusy(true, 'Sending');
  try {
    await post({ type: 'request', text: request });
    text.value = '';
  } catch {
    busy = send.disabled = false;
  }
});
text.addEventListener('keydown', (event) => {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault();
    $('ask').requestSubmit();
  }
});
$('forget').addEventListener('click', () => post({ type: 'forget' }).catch(() => {}));
document.querySelectorAll('.example').forEach((example) => {
  example.addEventListener('click', () => { text.value = example.textContent; text.focus(); });
});
setInterval(() => {
  if (busy && status.textContent.startsWith('The model is thinking')) {
    status.textContent = `The model is thinking, ${Math.round((Date.now() - since) / 1000)} s`;
  }
}, 1000);

// The first connection gives all the steps so far. After an interruption, only the missing ones.
const source = new EventSource('/.well-known/mercure?match=harness&last_event_id=earliest');
source.addEventListener('message', (event) => {
  const step = JSON.parse(event.data);
  if (step.number <= last) return;
  last = step.number;
  const atEnd = steps.scrollHeight - steps.scrollTop - steps.clientHeight < 80;
  SHOW[step.type]?.(step);
  if (atEnd || step.type === 'approval') steps.scrollTop = steps.scrollHeight;
});
source.addEventListener('error', lost);
source.addEventListener('open', () => { if (status.classList.contains('lost')) setBusy(busy, ''); });
