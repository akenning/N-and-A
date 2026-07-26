<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$setupError = null;
$issue = null;
try {
    $issue = get_issue001(db());
} catch (Throwable $e) {
    $setupError = $e->getMessage();
}

require_once dirname(__DIR__) . '/app/config.php';
$config = app_config();
$llmConfigured = trim((string)$config['llm']['api_key']) !== '';
?>
<!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Nagamix &amp; Agents - Independent Research Studio</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="app-shell">
    <aside class="sidebar">
      <div class="brand">
        <img class="logo" src="assets/logo.png" alt="Nagamix &amp; Agents">
        <div>
          <h1>Nagamix &amp; Agents</h1>
          <p>Independent Research Studio</p>
        </div>
      </div>

      <section class="panel compact">
        <div class="panel-title">Research Statement</div>
        <div class="abstract-box"><?= h(project_abstract()) ?></div>
      </section>

      <?php if ($issue): ?>
        <section class="panel compact">
          <div class="panel-title">Research Issue</div>
          <div class="abstract-box"><?= h($issue['summary']) ?></div>
        </section>
      <?php endif; ?>
    </aside>

    <main class="main">
      <?php if ($setupError): ?>
        <div class="error-box">
          <h2>セットアップが未完了です</h2>
          <p><?= h($setupError) ?></p>
          <p><code>mysql -u root -p ros_phase1 &lt; database/schema.sql</code> を実行してください。</p>
        </div>
      <?php else: ?>
        <div id="chatLog" class="chat-log"></div>

        <form id="composerForm" class="composer">
          <textarea id="composerInput" class="composer-input" placeholder="PIメモを書く" rows="1"></textarea>
          <button type="submit" class="composer-send" aria-label="Send">↑</button>
        </form>
      <?php endif; ?>
    </main>
  </div>

  <?php if ($issue): ?>
    <script>
      window.ROS = {
        issueId: <?= (int)$issue['id'] ?>,
        issueCode: <?= json_encode($issue['issue_code'], JSON_UNESCAPED_UNICODE) ?>,
        llmConfigured: <?= $llmConfigured ? 'true' : 'false' ?>,
      };
    </script>
    <script src="assets/app.js"></script>
  <?php endif; ?>
</body>
</html>
