<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/utils.php';
include __DIR__ . '/../partials/header.php';
?>
<div class="container container-narrow py-4">
  <h1 class="h4 mb-3">Ingresar con Passkey</h1>
  <p class="text-muted">Usá huella / FaceID / Windows Hello.</p>
  <button class="btn btn-primary" id="btn">Ingresar con Passkey</button>
  <div class="mt-3 text-danger" id="err"></div>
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

document.getElementById('btn').addEventListener('click', async ()=>{
  err('');
  try {
    const optRes = await fetch('passkey_login_options.php', {cache:'no-store'});
    const opts = await optRes.json();

    opts.publicKey.challenge = base64urlToBuffer(opts.publicKey.challenge);

    if (opts.publicKey.allowCredentials) {
      opts.publicKey.allowCredentials = opts.publicKey.allowCredentials.map(c => ({
        ...c,
        id: base64urlToBuffer(c.id)
      }));
    }

    const cred = await navigator.credentials.get(opts);

    const payload = {
      credentialId: bufferToBase64url(cred.rawId),
      clientDataJSON: bufferToBase64url(cred.response.clientDataJSON),
      authenticatorData: bufferToBase64url(cred.response.authenticatorData),
      signature: bufferToBase64url(cred.response.signature),
      userHandle: cred.response.userHandle ? bufferToBase64url(cred.response.userHandle) : ''
    };

    const done = await postForm('passkey_login_finish.php', payload);
    location.href = done.redirect || 'index.php';
  } catch(e) {
    err(e.message || String(e));
  }
});
</script>
<?php include __DIR__ . '/../partials/footer.php'; ?>
