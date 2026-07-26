const state = {
  issueId: window.ROS.issueId,
  llmConfigured: window.ROS.llmConfigured,
  pendingMemoEvidenceId: null,
};

const DEFAULT_QUERY = {
  query_text: 'generative AI tutoring knowledge acquisition retention',
  search_intent: 'AI TutorがKnowledge Acquisitionをどう支援しているかを確認する',
};

const $ = (id) => document.getElementById(id);
const chatLog = $('chatLog');

function escapeHtml(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}

async function api(path, payload = null) {
  const options = payload
    ? {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      }
    : { method: 'GET' };

  const res = await fetch(path, options);
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data.ok) {
    const message = data.error || `HTTP ${res.status}`;
    throw new Error(message);
  }
  return data;
}

function scrollToBottom() {
  chatLog.scrollTop = chatLog.scrollHeight;
}

function addBubble(role, html) {
  const wrap = document.createElement('div');
  wrap.className = `bubble ${role}`;
  wrap.innerHTML = html;
  chatLog.appendChild(wrap);
  scrollToBottom();
  return wrap;
}

function addPiText(text) {
  return addBubble('pi', `<div class="bubble-content"><p>${escapeHtml(text)}</p></div>`);
}

function addSystemText(text) {
  return addBubble('system', `<div class="bubble-content"><p>${escapeHtml(text)}</p></div>`);
}

function startNewQueryRequest() {
  addPiText('PI Requested New Query');
  showQueryProposal({ query_text: '', search_intent: '' });
}

function addRequestQueryPrompt() {
  const bubble = addBubble('pi', `
    <div class="bubble-content">
      <div class="bubble-actions">
        <button type="button" class="button secondary request-query-continue-btn">Request Query</button>
      </div>
    </div>
  `);
  const btn = bubble.querySelector('.request-query-continue-btn');
  btn.addEventListener('click', () => {
    btn.disabled = true;
    startNewQueryRequest();
  });
}

function addAnalystShell(introText) {
  return addBubble('analyst', `
    <img class="bubble-avatar" src="assets/ai-icon.png" alt="Issue Analyst">
    <div class="bubble-content">
      <div class="bubble-name">Issue Analyst</div>
      <p>${escapeHtml(introText)}</p>
    </div>
  `);
}

function showQueryProposal(query) {
  const editable = !query.query_text;
  const bubble = addAnalystShell('こちらでクエリを実行したいと思うのですが、実行してよいですか？');
  const content = bubble.querySelector('.bubble-content');

  const card = document.createElement('div');
  card.className = 'query-card';
  card.innerHTML = `
    <label class="query-check">
      <input type="checkbox" checked disabled>
      <div class="query-check-body">
        ${editable
          ? `<input type="text" class="input query-text-input" placeholder="検索クエリを入力">`
          : `<div class="query-text-display">${escapeHtml(query.query_text)}</div>`}
        <div class="query-reason">${escapeHtml(query.search_intent || '')}</div>
      </div>
    </label>
  `;
  content.appendChild(card);

  const actions = document.createElement('div');
  actions.className = 'bubble-actions';
  actions.innerHTML = `
    <button type="button" class="button primary approve-query-btn">Approve Selected &amp; Run OpenAlex</button>
    <button type="button" class="button secondary revise-query-btn">Request Revision</button>
  `;
  content.appendChild(actions);

  actions.querySelector('.revise-query-btn').addEventListener('click', () => {
    const display = card.querySelector('.query-text-display');
    if (!display) return;
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'input query-text-input';
    input.value = query.query_text;
    display.replaceWith(input);
    input.focus();
  });

  actions.querySelector('.approve-query-btn').addEventListener('click', async (ev) => {
    const input = card.querySelector('.query-text-input');
    const queryText = (input ? input.value : query.query_text).trim();
    if (!queryText) {
      if (input) input.focus();
      return;
    }

    actions.querySelectorAll('button').forEach((btn) => { btn.disabled = true; });
    addPiText('PI Approved: Run Queries');

    const loading = addSystemText('OpenAlexを検索しています...');
    try {
      const data = await api('api/search_openalex.php', {
        issue_id: state.issueId,
        query: queryText,
        search_intent: query.search_intent || '',
      });
      loading.remove();
      renderEvidenceResults(data.evidence_candidates || [], data.mock_llm);
    } catch (err) {
      loading.remove();
      addSystemText(`検索に失敗しました: ${err.message}`);
    }
  });

  scrollToBottom();
}

function renderEvidenceResults(items, mockLlm) {
  const bubble = addAnalystShell(
    'OpenAlex検索結果から、このissueに使えそうなEvidence候補を抽出しました。確認と判断をお願いします。'
  );
  const content = bubble.querySelector('.bubble-content');

  if (mockLlm) {
    const warn = document.createElement('div');
    warn.className = 'warning-box';
    warn.textContent = 'LLM_API_KEYが未設定のため、簡易分類で表示しています。';
    content.appendChild(warn);
  }

  if (!items.length) {
    const empty = document.createElement('p');
    empty.className = 'muted';
    empty.textContent = 'OpenAlexから候補が見つかりませんでした。';
    content.appendChild(empty);
    return;
  }

  items.forEach((item) => {
    content.appendChild(renderEvidenceCard(item));
  });

  scrollToBottom();
}

function renderEvidenceCard(item) {
  const card = document.createElement('div');
  card.className = 'evidence-card';
  card.dataset.evidenceId = item.id;

  card.innerHTML = `
    <h3>${escapeHtml(item.paper_title)}</h3>
    <div class="meta">
      ${escapeHtml(item.authors_text || 'Unknown authors')} | ${escapeHtml(item.publication_year || 'n.d.')} |
      ${escapeHtml(item.venue_name || 'Unknown venue')} | cited by ${escapeHtml(item.cited_by_count ?? 0)}
    </div>
    <span class="badge ${escapeHtml(item.classification)}">${escapeHtml(item.classification)}</span>
    <div class="evidence-field"><strong>Reason:</strong> ${escapeHtml(item.reason)}</div>
    <div class="evidence-field"><strong>Suggested use:</strong> ${escapeHtml(item.suggested_use)}</div>
    <div class="bubble-actions">
      <button type="button" class="button primary accept-btn">Accept Evidence</button>
      <button type="button" class="button secondary reject-btn">Reject</button>
    </div>
  `;

  const actions = card.querySelector('.bubble-actions');

  actions.querySelector('.accept-btn').addEventListener('click', () => decideEvidence(item, card, 'accepted'));
  actions.querySelector('.reject-btn').addEventListener('click', () => decideEvidence(item, card, 'rejected'));

  return card;
}

async function decideEvidence(item, card, decision) {
  const actions = card.querySelectorAll('.bubble-actions button');
  actions.forEach((btn) => { btn.disabled = true; });

  try {
    await api('api/update_evidence.php', {
      evidence_candidate_id: item.id,
      decision,
    });

    card.classList.add('decided', decision);
    const label = decision === 'accepted' ? 'PI Accepted Evidence' : 'PI Rejected Evidence';
    addPiText(`${label}:\n${item.paper_title}`);

    state.pendingMemoEvidenceId = item.id;
    $('composerInput').focus();
  } catch (err) {
    actions.forEach((btn) => { btn.disabled = false; });
    addSystemText(`保存に失敗しました: ${err.message}`);
  }
}

async function submitComposer(text) {
  if (state.pendingMemoEvidenceId) {
    const evidenceId = state.pendingMemoEvidenceId;
    state.pendingMemoEvidenceId = null;
    addPiText(`PI Memo:\n${text}`);
    try {
      await api('api/update_evidence.php', {
        evidence_candidate_id: evidenceId,
        pi_note: text,
      });
    } catch (err) {
      addSystemText(`メモの保存に失敗しました: ${err.message}`);
    }
    addRequestQueryPrompt();
    return;
  }

  addPiText(text);
}

$('composerForm').addEventListener('submit', (ev) => {
  ev.preventDefault();
  const input = $('composerInput');
  const text = input.value.trim();
  if (!text) return;
  input.value = '';
  submitComposer(text);
});

if (!state.llmConfigured) {
  addSystemText('LLM_API_KEYが未設定です。Evidence分類は簡易フォールバックで動きます。');
}
addPiText('私はPIです。では早速、文献検索を始めましょう。');
showQueryProposal(DEFAULT_QUERY);
