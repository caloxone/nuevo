<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$settings = json_decode(@file_get_contents(SETTINGS_FILE), true);
if (!is_array($settings)) $settings = ["wheel_numbers"=>range(1,12)];
$numbers = $settings["wheel_numbers"] ?? range(1,12);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ruleta</title>
<style>
  body{font-family:system-ui,Arial;background:#f6f3ef;margin:0;display:flex;justify-content:center;}
  .wrap{width:min(560px,96vw);padding:18px;position:relative;}
  h1{text-align:center;font-size:34px;margin:10px 0 18px;}
  .wheelBox{position:relative;display:flex;justify-content:center;align-items:center;}
  canvas{border-radius:50%;box-shadow:0 10px 30px rgba(0,0,0,.12);transform:rotate(0deg);will-change:transform;}
  .pointer{position:absolute;top:-6px;left:50%;transform:translateX(-50%);width:0;height:0;border-left:14px solid transparent;border-right:14px solid transparent;border-bottom:26px solid #c0392b;z-index:5;}
  .overlay{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;}
  .overlay span{background:rgba(0,0,0,.55);color:#fff;padding:12px 18px;border-radius:10px;font-size:26px;}
  .playersBox{display:flex;gap:10px;justify-content:center;margin:10px 0;}
  .pbtn{width:44px;height:44px;border-radius:12px;font-size:22px;font-weight:900;border:0;cursor:pointer;}
  .minus{background:#111827;color:#fff;}
  .plus{background:#16a34a;color:#fff;}
  input{width:120px;text-align:center;font-size:16px;padding:10px;border-radius:10px;border:1px solid #ddd;}
  .controls{display:flex;gap:12px;justify-content:center;margin:16px 0;}
  button{border:0;padding:12px 18px;border-radius:10px;font-weight:700;cursor:pointer;}
  #btnSpin{background:#1e88e5;color:#fff;}
  #btnReset{background:#e57373;color:#fff;}
  .result{text-align:center;font-size:18px;margin-top:8px;min-height:28px;}
  #pickedList{text-align:center;font-size:14px;margin-top:10px;word-break:break-word;}
  /* Admin ⋮ */
  .kebab{position:absolute;top:14px;right:14px;width:44px;height:44px;border-radius:12px;background:#111827;color:#fff;font-size:22px;display:flex;align-items:center;justify-content:center;cursor:pointer;}
  /* Modal */
  .modalBack{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;align-items:center;justify-content:center;padding:16px;}
  .modal{background:#fff;border-radius:16px;padding:16px;width:min(360px,90vw);box-shadow:0 18px 40px rgba(0,0,0,.25);}
  .modal h3{margin:0 0 10px;}
  .modalRow{display:flex;gap:10px;}
  .modalRow input{flex:1;}
  .modalRow button{background:#1e88e5;color:#fff;}
  .cancel{margin-top:10px;background:#e5e7eb;color:#111;width:100%;}
  /* DEBUG */
  #debugBox{margin-top:10px;background:#111827;color:#fff;border-radius:12px;padding:10px;display:none;font-size:12px;white-space:pre-wrap;}
</style>
</head>

<body>
<div class="wrap">
  <div class="kebab" id="btnAdmin">⋮</div>

  <h1>La Ruleta</h1>

  <div class="wheelBox">
    <div class="pointer"></div>
    <canvas id="wheel" width="420" height="420"></canvas>
    <div class="overlay" id="overlay"><span>clic para girar</span></div>
  </div>

  <div class="playersBox">
    <button class="pbtn minus" id="minus">−</button>
    <input id="players" type="number" value="1" min="1">
    <button class="pbtn plus" id="plus">+</button>
  </div>

  <div class="controls">
    <button id="btnSpin">Iniciar</button>
    <button id="btnReset">Reiniciar</button>
  </div>

  <div class="result" id="result"></div>
  <div id="pickedList"></div>
  <div id="debugBox"></div>
</div>

<!-- Modal Admin -->
<div class="modalBack" id="modalBack">
  <div class="modal">
    <h3>Administrador</h3>
    <div class="modalRow">
      <input id="pin" type="password" placeholder="PIN">
      <button id="pinOk">Entrar</button>
    </div>
    <button class="cancel" id="pinCancel">Cancelar</button>
  </div>
</div>

<script>
const numbers = <?= json_encode(array_values($numbers)) ?>;

const canvas = document.getElementById("wheel");
const ctx = canvas.getContext("2d");
const overlay = document.getElementById("overlay");
const resultEl = document.getElementById("result");
const pickedList = document.getElementById("pickedList");
const debugBox = document.getElementById("debugBox");

let angleDeg = 0;
let spinning = false;
let disabled = new Set();

function showDebug(msg){
  debugBox.style.display = "block";
  debugBox.textContent = msg;
}

function clearDebug(){
  debugBox.style.display = "none";
  debugBox.textContent = "";
}

function drawWheel(){
  const w = canvas.width, h = canvas.height;
  const cx = w/2, cy = h/2;
  const r = Math.min(cx, cy) - 8;
  ctx.clearRect(0,0,w,h);

  const seg = 2*Math.PI / numbers.length;
  const colors = ['#4d79ff','#ff6b6b','#98ff98','#f1d8a6','#d8b4fe'];

  numbers.forEach((n,i)=>{
    const start = i*seg;
    const end = start + seg;
    const off = disabled.has(n);

    ctx.beginPath();
    ctx.moveTo(cx,cy);
    ctx.arc(cx,cy,r,start,end);
    ctx.closePath();
    ctx.fillStyle = off ? '#c9c9c9' : colors[i%colors.length];
    ctx.fill();

    ctx.save();
    ctx.translate(cx,cy);
    ctx.rotate(start + seg/2);
    ctx.textAlign="right";
    ctx.font="bold 26px system-ui";
    ctx.fillStyle = off ? '#666' : '#111';
    ctx.fillText(n, r-16, 10);

    if(off){
      ctx.strokeStyle = '#b91c1c';
      ctx.lineWidth = 6;
      ctx.beginPath();
      ctx.moveTo(r-160, 0);
      ctx.lineTo(r-5, 0);
      ctx.stroke();

      ctx.font="bold 36px system-ui";
      ctx.fillStyle = '#b91c1c';
      ctx.fillText("✖", r-105, 46);
    }
    ctx.restore();
  });

  ctx.beginPath();
  ctx.arc(cx,cy,34,0,2*Math.PI);
  ctx.fillStyle="#fff";
  ctx.fill();
}

function renderPicked(){
  pickedList.innerHTML = "Números: " + numbers.map(n=>{
    if(disabled.has(n)){
      return `<span style="text-decoration:line-through;font-weight:900;color:#b91c1c;margin:0 6px">${n}</span>`;
    }
    return `<span style="margin:0 6px;font-weight:800">${n}</span>`;
  }).join("");
}

/* CSS giro garantizado */
function rotateCanvasTo(newAngleDeg){
  canvas.style.transition = "none";
  canvas.style.transform = `rotate(${angleDeg}deg)`;
  void canvas.offsetHeight; // reflow

  requestAnimationFrame(()=>{
    canvas.style.transition = "transform 1.6s cubic-bezier(.17,.67,.32,1.1)";
    canvas.style.transform = `rotate(${newAngleDeg}deg)`;
  });
}

function spinAnimation(target){
  const i = numbers.indexOf(target);
  const segDeg = 360 / numbers.length;
  const centerDeg = (i * segDeg) + (segDeg/2);

  const vueltas = 3 + Math.floor(Math.random()*2);
  let targetRot = 270 - centerDeg;
  while (targetRot < -360) targetRot += 360;
  while (targetRot > 360) targetRot -= 360;

  const newAngle = angleDeg + (vueltas*360) + targetRot;

  rotateCanvasTo(newAngle);

  setTimeout(()=>{
    angleDeg = newAngle;
    spinning = false;

    disabled.add(target);
    drawWheel();
    renderPicked();
    resultEl.textContent = "Resultado: " + target;
  }, 1650);
}

async function spin(){
  if(spinning) return;
  clearDebug();

  if(disabled.size >= numbers.length){
    resultEl.textContent = "No quedan números";
    return;
  }

  spinning = true;
  overlay.style.display = "none";
  resultEl.textContent = "Girando...";

  const players = parseInt(document.getElementById("players").value || "1", 10);
  const excluded = Array.from(disabled);

  try{
    const res = await fetch("./spin.php", {
      method:"POST",
      headers:{"Content-Type":"application/json"},
      body: JSON.stringify({ players, excluded })
    });

    const text = await res.text();

    if(!res.ok){
      spinning = false;
      resultEl.textContent = "Error HTTP: " + res.status;
      showDebug("Respuesta NO OK (HTTP " + res.status + "):\n\n" + text);
      return;
    }

    let data;
    try{
      data = JSON.parse(text);
    } catch(e){
      spinning = false;
      resultEl.textContent = "spin.php no devolvió JSON";
      showDebug("No es JSON. Recibí esto:\n\n" + text);
      return;
    }

    if(!data.ok){
      spinning = false;
      resultEl.textContent = "Error: " + (data.error || "desconocido");
      showDebug("JSON recibido:\n" + JSON.stringify(data, null, 2));
      return;
    }

    if(disabled.has(data.number)){
      spinning = false;
      resultEl.textContent = "Número repetido, vuelve a girar";
      showDebug("Número repetido devuelto: " + data.number);
      return;
    }

    spinAnimation(data.number);

  }catch(err){
    spinning = false;
    resultEl.textContent = "Error de conexión con spin.php";
    showDebug(String(err));
  }
}

document.getElementById("btnSpin").onclick = spin;
canvas.onclick = spin;

document.getElementById("btnReset").onclick = ()=>{
  if(spinning) return;
  clearDebug();

  canvas.style.transition = "none";
  angleDeg = 0;
  canvas.style.transform = "rotate(0deg)";
  void canvas.offsetHeight;

  disabled.clear();
  overlay.style.display = "flex";
  resultEl.textContent = "";
  drawWheel();
  renderPicked();
};

const playersInput = document.getElementById("players");
document.getElementById("minus").onclick = ()=> playersInput.value = Math.max(1,(+playersInput.value||1)-1);
document.getElementById("plus").onclick  = ()=> playersInput.value = (+playersInput.value||1)+1;

/* Admin ⋮ */
const modal = document.getElementById("modalBack");
document.getElementById("btnAdmin").onclick = ()=> {
  modal.style.display="flex";
  document.getElementById("pin").value = "";
  document.getElementById("pin").focus();
};
document.getElementById("pinCancel").onclick = ()=> modal.style.display="none";
document.getElementById("pinOk").onclick = async ()=>{
  clearDebug();
  const pin = document.getElementById("pin").value.trim();
  try{
    const res = await fetch("./verify_pin.php",{
      method:"POST",
      headers:{"Content-Type":"application/json"},
      body: JSON.stringify({ pin })
    });
    const text = await res.text();
    let data;
    try{ data = JSON.parse(text); } catch(e){
      showDebug("verify_pin.php no devolvió JSON:\n\n" + text);
      return;
    }
    if(data.ok) location.href="./admin.php";
    else alert("PIN incorrecto");
  }catch(err){
    showDebug("Error verify_pin.php: " + String(err));
  }
};

drawWheel();
renderPicked();
</script>
</body>
</html>
