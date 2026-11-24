/* The QR scanner on qr.php. Its words come from the page as JSON. */
(function () {
  var T = {};
  try { T = JSON.parse(document.getElementById('scan-text').textContent); } catch (e) { return; }
  var btn = document.getElementById('scanStart'), video = document.getElementById('scanVideo');
  var out = document.getElementById('scanResult'), stream = null, timer = null;
  if (!btn) return;
  if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
    document.getElementById('scanUnsupported').hidden = false;
    btn.hidden = true;
    return;
  }
  var detector = new BarcodeDetector({ formats: ['qr_code'] });
  function stop() {
    clearInterval(timer); timer = null;
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    video.hidden = true;
    btn.lastChild.textContent = T.start;
  }
  btn.addEventListener('click', function () {
    if (stream) { stop(); return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
      stream = s; video.srcObject = s; video.hidden = false; video.play();
      btn.lastChild.textContent = T.stop;
      timer = setInterval(function () {
        detector.detect(video).then(function (codes) {
          if (!codes.length) return;
          var parts = codes[0].rawValue.split('|');
          if (parts[0] !== 'TKL' || !/^01[3-9]\d{8}$/.test(parts[1])) {
            out.textContent = T.notOurs;
            return;
          }
          stop();
          out.textContent = T.found.replace('{who}', parts[2] || parts[1]);
          location.href = 'send_money.php?to=' + encodeURIComponent(parts[1])
                        + (parts[3] ? '&amount=' + encodeURIComponent(parts[3]) : '');
        }).catch(function () {});
      }, 350);
    }).catch(function () { out.textContent = T.denied; });
  });
})();
