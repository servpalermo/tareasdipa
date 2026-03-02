<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();

$st = db()->prepare("SELECT id, created_at, last_used_at, transports FROM user_passkeys WHERE user_id=? ORDER BY id DESC");
$st->execute([(int)$u['id']]);
$keys = $st->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Mis Passkeys</h1>
  <a class="btn btn-outline-secondary btn-sm" href="profile.php">Volver</a>
</div>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <button class="btn btn-primary" id="btnReg">Registrar nueva Passkey</button>
    <div class="text-danger mt-2" id="err"></div>
    <div class="text-muted small mt-2">En iPhone/Android te va a pedir FaceID/huella.</div>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold">Registradas</div>
  <div class="card-body table-responsive">
    <table class="table table-sm align-middle">
      <thead><tr><th>ID</th><th>Creada</th><th>Último uso</th><th>Transports</th></tr></thead>
      <tbody>
      <?php foreach($keys as $k): ?>
        <tr>
          <td class="text-mono"><?=h((string)$k['id'])?></td>
          <td class="text-mono small"><?=h((string)$k['created_at'])?></td>
          <td class="text-mono small"><?=h((string)($k['last_used_at'] ?? '—'))?></td>
          <td class="text-muted small"><?=h((string)($k['transports'] ?? ''))?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
const err = (m)=>document.getElementById('err').textContent = m || '';

function base64urlToBuffer(base64url) {
  const padding = '='.repeat((4 - (base64url.length % 4)) % 4);
  const base64 = (base64url + padding).replace(/-/g,'+').replace(/_/g,'/');
  const raw = atob(base64);
  const buf = new ArrayBuffer(raw.length);
  const bytes = new Uint8Array(buf);
  for (let i=0; i<raw.length; i++) bytes[i] = raw.charCodeAt(i);
  return buf;
}
function bufferToBase64url(buffer) {
  const bytes = new Uint8Array(buffer);
  let bin = '';
  for (const b of bytes) bin += String.fromCharCode(b);
  return btoa(bin).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
}

async function postForm(url, data){
  const form = new FormData();
  for (const [k,v] of Object.entries(data)) form.append(k,v);
  const res = await fetch(url, {method:'POST', body: form});
  const json = await res.json().catch(()=>null);
  if (!res.ok || !json || !json.ok) throw new Error(json?.error || ('HTTP '+res.status));
  return json;
}

document.getElementById('btnReg').addEventListener('click', async ()=>{
  err('');
  try {
    const optRes = await fetch('passkey_register_options.php', {cache:'no-store'});
    const opts = await optRes.json();

    opts.publicKey.challenge = base64urlToBuffer(opts.publicKey.challenge);
    opts.publicKey.user.id = base64urlToBuffer(opts.publicKey.user.id);

    if (opts.publicKey.excludeCredentials) {
      opts.publicKey.excludeCredentials = opts.publicKey.excludeCredentials.map(c => ({
        ...c,
        id: base64urlToBuffer(c.id)
      }));
    }

    const cred = await navigator.credentials.create(opts);

    const payload = {
      clientDataJSON: bufferToBase64url(cred.response.clientDataJSON),
      attestationObject: bufferToBase64url(cred.response.attestationObject),
      transports: (cred.response.getTransports ? cred.response.getTransports().join(',') : '')
    };

    await postForm('passkey_register_finish.php', payload);
    location.reload();
  } catch(e) {
    err(e.message || String(e));
  }
});
</script>
<?php include __DIR__ . '/../partials/footer.php'; ?>
