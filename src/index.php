<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/evolution.php';
require_once __DIR__ . '/auth.php';

$route = $_GET['route'] ?? '';
$route = trim($route, '/');
$method = $_SERVER['REQUEST_METHOD'];

// =====================
// ROTAS DO WEBHOOK
// =====================

if ($route === 'webhook' && $method === 'POST') {
    handleWebhook();
    exit;
}

// =====================
// ROTAS ADMIN
// =====================

if ($route === 'admin/login') {
    handleLogin();
    exit;
}

if ($route === 'admin/logout') {
    doLogout();
    exit;
}

if (str_starts_with($route, 'admin')) {
    requireAuth();

    switch ($route) {
        case 'admin':
        case 'admin/':
            renderAdmin();
            break;
        case 'admin/save':
            handleSaveConfig();
            break;
        case 'admin/qrcode':
            handleQRCode();
            break;
        case 'admin/status':
            handleStatus();
            break;
        case 'admin/test':
            handleTest();
            break;
        default:
            http_response_code(404);
            echo 'Pagina nao encontrada';
    }
    exit;
}

// Root
if ($route === '') {
    header('Location: /admin');
    exit;
}

http_response_code(404);
echo 'Not Found';

// =====================
// HANDLERS
// =====================

function handleWebhook(): void {
    header('Content-Type: application/json');

    // Validar secret
    $secret = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
    if (!hash_equals(WEBHOOK_SECRET, $secret)) {
        writeLog('WARN', 'Webhook recebido com secret invalido', ['ip' => $_SERVER['REMOTE_ADDR']]);
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        return;
    }

    $body = file_get_contents('php://input');
    $data = json_decode($body, true);

    if (empty($data)) {
        http_response_code(400);
        echo json_encode(['error' => 'Payload invalido']);
        return;
    }

    $phone   = $data['owner_phone'] ?? '';
    $message = $data['message'] ?? '';

    if (empty($phone) || empty($message)) {
        writeLog('WARN', 'Webhook sem phone ou message', ['data' => $data]);
        http_response_code(400);
        echo json_encode(['error' => 'owner_phone e message sao obrigatorios']);
        return;
    }

    writeLog('INFO', 'Webhook recebido', ['phone' => $phone]);

    $result = sendWhatsAppMessage($phone, $message);

    if ($result['success']) {
        http_response_code(200);
        echo json_encode(['status' => 'sent']);
    } else {
        http_response_code(502);
        echo json_encode(['error' => $result['error'] ?? 'Falha ao enviar mensagem']);
    }
}

function handleLogin(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $password = $_POST['password'] ?? '';
        if (doLogin($password)) {
            header('Location: /admin');
            exit;
        }
        renderLoginPage('Senha incorreta.');
        return;
    }
    renderLoginPage();
}

function handleSaveConfig(): void {
    $url      = trim($_POST['evolution_url'] ?? '');
    $apikey   = trim($_POST['evolution_apikey'] ?? '');
    $instance = trim($_POST['evolution_instance'] ?? 'webhook');

    if ($url) setSetting('evolution_url', $url);
    if ($apikey) setSetting('evolution_apikey', encryptValue($apikey));
    if ($instance) setSetting('evolution_instance', $instance);

    writeLog('INFO', 'Configuracoes salvas pelo admin');
    header('Location: /admin?saved=1');
    exit;
}

function handleQRCode(): void {
    header('Content-Type: application/json');
    $result = getQRCode();
    echo json_encode($result);
}

function handleStatus(): void {
    header('Content-Type: application/json');
    $result = getInstanceStatus();
    echo json_encode($result);
}

function handleTest(): void {
    header('Content-Type: application/json');
    $phone   = $_POST['phone'] ?? '';
    $message = $_POST['message'] ?? 'Teste de envio via webhook!';

    if (empty($phone)) {
        echo json_encode(['error' => 'Informe um numero']);
        return;
    }

    $result = sendWhatsAppMessage($phone, $message);
    echo json_encode($result);
}

// =====================
// VIEWS
// =====================

function renderLoginPage(string $error = ''): void {
    ?><!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin - Login</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: sans-serif; background: #f0f0f0; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
  .card { background: #fff; padding: 2rem; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,.15); width: 320px; }
  h1 { font-size: 1.2rem; margin-bottom: 1.5rem; text-align: center; }
  input { width: 100%; padding: .6rem; margin-bottom: 1rem; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; }
  button { width: 100%; padding: .7rem; background: #25d366; color: #fff; border: none; border-radius: 4px; font-size: 1rem; cursor: pointer; }
  .error { color: red; font-size: .85rem; margin-bottom: 1rem; }
</style>
</head>
<body>
<div class="card">
  <h1>WhatsApp Webhook</h1>
  <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <form method="POST">
    <input type="password" name="password" placeholder="Senha" required autofocus>
    <button type="submit">Entrar</button>
  </form>
</div>
</body>
</html>
    <?php
}

function renderAdmin(): void {
    $saved    = isset($_GET['saved']);
    $url      = getSetting('evolution_url');
    $instance = getSetting('evolution_instance', 'webhook');
    $logs     = getLogs(30);
    ?><!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin - Webhook WhatsApp</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: sans-serif; background: #f5f5f5; color: #333; }
  header { background: #128c7e; color: #fff; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; }
  header a { color: #fff; font-size: .85rem; }
  .container { max-width: 800px; margin: 1.5rem auto; padding: 0 1rem; }
  .card { background: #fff; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.1); padding: 1.5rem; margin-bottom: 1.5rem; }
  h2 { font-size: 1rem; margin-bottom: 1rem; border-bottom: 1px solid #eee; padding-bottom: .5rem; }
  label { display: block; font-size: .85rem; margin-bottom: .25rem; color: #555; }
  input[type=text], input[type=password], input[type=url] {
    width: 100%; padding: .5rem; border: 1px solid #ccc; border-radius: 4px;
    margin-bottom: .75rem; font-size: .95rem;
  }
  .btn { padding: .5rem 1rem; border: none; border-radius: 4px; cursor: pointer; font-size: .9rem; }
  .btn-green { background: #25d366; color: #fff; }
  .btn-blue  { background: #128c7e; color: #fff; }
  .btn-gray  { background: #888; color: #fff; }
  .status-badge { display: inline-block; padding: .25rem .75rem; border-radius: 12px; font-size: .8rem; font-weight: bold; }
  .open    { background: #d4edda; color: #155724; }
  .closed  { background: #f8d7da; color: #721c24; }
  .unknown { background: #e2e3e5; color: #383d41; }
  #qr-box img { max-width: 200px; margin-top: .5rem; }
  .log-box { background: #1e1e1e; color: #ccc; font-family: monospace; font-size: .75rem;
             padding: 1rem; border-radius: 4px; max-height: 250px; overflow-y: auto; }
  .log-box p { margin-bottom: .2rem; }
  .success-msg { color: green; font-size: .85rem; margin-bottom: 1rem; }
  #test-result { margin-top: .75rem; font-size: .85rem; }
  .row { display: flex; gap: .75rem; align-items: flex-end; }
  .row input { margin-bottom: 0; }
  .flex-1 { flex: 1; }
</style>
</head>
<body>
<header>
  <span>WhatsApp Webhook Admin</span>
  <a href="/admin/logout">Sair</a>
</header>
<div class="container">

<?php if ($saved): ?>
  <p class="success-msg">Configuracoes salvas com sucesso!</p>
<?php endif; ?>

<!-- CONFIG -->
<div class="card">
  <h2>Configuracoes da Evolution API</h2>
  <form method="POST" action="/admin/save">
    <label>URL da Evolution API</label>
    <input type="url" name="evolution_url" value="<?= htmlspecialchars($url) ?>" placeholder="https://sua-evolution-api.com" required>

    <label>API Key (deixe em branco para manter a atual)</label>
    <input type="password" name="evolution_apikey" placeholder="••••••••••••••••">

    <label>Nome da Instancia</label>
    <input type="text" name="evolution_instance" value="<?= htmlspecialchars($instance) ?>" placeholder="webhook">

    <button type="submit" class="btn btn-green">Salvar</button>
  </form>
</div>

<!-- STATUS + QR -->
<div class="card">
  <h2>Conexao WhatsApp</h2>
  <p>Status: <span id="status-badge" class="status-badge unknown">Verificando...</span></p>
  <br>
  <button class="btn btn-blue" onclick="checkStatus()">Verificar Status</button>
  &nbsp;
  <button class="btn btn-gray" onclick="loadQR()">Gerar QR Code</button>
  <div id="qr-box" style="margin-top:1rem;"></div>
</div>

<!-- TESTE -->
<div class="card">
  <h2>Testar Envio</h2>
  <div class="row">
    <div class="flex-1">
      <label>Numero (com DDI, ex: 5511999999999)</label>
      <input type="text" id="test-phone" placeholder="5511999999999">
    </div>
    <button class="btn btn-green" onclick="testSend()">Enviar Teste</button>
  </div>
  <div id="test-result"></div>
</div>

<!-- LOGS -->
<div class="card">
  <h2>Logs Recentes</h2>
  <div class="log-box">
    <?php foreach ($logs as $line): ?>
      <p><?= htmlspecialchars(trim($line)) ?></p>
    <?php endforeach; ?>
    <?php if (empty($logs)): ?><p>Nenhum log ainda.</p><?php endif; ?>
  </div>
  <br>
  <button class="btn btn-gray" onclick="location.reload()">Atualizar</button>
</div>

<!-- WEBHOOK INFO -->
<div class="card">
  <h2>URL do Webhook</h2>
  <p style="font-family:monospace;font-size:.9rem;background:#f0f0f0;padding:.5rem;border-radius:4px;">
    POST http://&lt;IP_DA_VPS&gt;:3000/webhook
  </p>
  <p style="margin-top:.5rem;font-size:.85rem;color:#555;">Header obrigatorio: <code>X-Webhook-Secret: &lt;seu_secret&gt;</code></p>
</div>

</div>

<script>
async function checkStatus() {
  const badge = document.getElementById('status-badge');
  badge.textContent = 'Verificando...';
  badge.className = 'status-badge unknown';
  try {
    const r = await fetch('/admin/status');
    const j = await r.json();
    const state = j?.data?.instance?.state || j?.data?.state || 'unknown';
    badge.textContent = state;
    badge.className = 'status-badge ' + (state === 'open' ? 'open' : (state === 'close' ? 'closed' : 'unknown'));
  } catch(e) {
    badge.textContent = 'Erro';
    badge.className = 'status-badge closed';
  }
}

async function loadQR() {
  const box = document.getElementById('qr-box');
  box.innerHTML = '<p>Carregando...</p>';
  try {
    const r = await fetch('/admin/qrcode');
    const j = await r.json();
    const qr = j?.data?.qrcode?.base64 || j?.data?.base64 || '';
    if (qr) {
      box.innerHTML = '<img src="' + qr + '" alt="QR Code">';
    } else {
      box.innerHTML = '<p>QR Code nao disponivel. Verifique se a instancia existe e a API Key esta correta.</p>';
    }
  } catch(e) {
    box.innerHTML = '<p>Erro ao carregar QR Code.</p>';
  }
}

async function testSend() {
  const phone = document.getElementById('test-phone').value;
  const res   = document.getElementById('test-result');
  if (!phone) { res.textContent = 'Informe um numero.'; return; }
  res.textContent = 'Enviando...';
  const fd = new FormData();
  fd.append('phone', phone);
  fd.append('message', 'Teste do webhook WhatsApp! ' + new Date().toLocaleString());
  try {
    const r = await fetch('/admin/test', { method: 'POST', body: fd });
    const j = await r.json();
    res.textContent = j.success ? 'Mensagem enviada com sucesso!' : ('Erro: ' + (j.error || JSON.stringify(j)));
    res.style.color  = j.success ? 'green' : 'red';
  } catch(e) {
    res.textContent = 'Erro de conexao.';
    res.style.color = 'red';
  }
}

// Verificar status ao carregar
checkStatus();
</script>
</body>
</html>
    <?php
}
