var WebcamCapture = (function () {
    function init(inputId) {
        var photoInput = document.getElementById(inputId) || document.getElementsByName(inputId)[0];
        if (!photoInput) {
            console.error('WebcamCapture: Campo de entrada não encontrado:', inputId);
            return;
        }

        if (document.getElementById('btn-webcam-' + inputId)) return;

        var labelButton = photoInput.nextElementSibling;

        // --- BOTÃO ABRIR/FECHAR CÂMERA ---
        var btnStart = document.createElement('button');
        btnStart.innerText = 'Abrir Câmera';
        btnStart.type = 'button';
        btnStart.className = 'btn-webcam btn-green';
        btnStart.id = 'btn-webcam-' + inputId;

        if (labelButton && labelButton.tagName.toLowerCase() === 'label') {
            labelButton.parentNode.insertBefore(btnStart, labelButton.nextSibling);
        } else {
            photoInput.parentNode.insertBefore(btnStart, photoInput.nextSibling);
        }

        // --- ESTRUTURA DE UI (VÍDEO E CONTROLES) ---
        var uiWrapper = document.createElement('div');
        uiWrapper.id = 'webcam-ui-' + inputId;
        uiWrapper.className = 'webcam-ui-wrapper';

        uiWrapper.innerHTML =
            '<div class="webcam-box escuro">' +
                '<select id="select-cam-' + inputId + '"></select>' +
                '<video id="vid-' + inputId + '" width="240" height="320" autoplay playsinline muted></video>' +
                '<canvas id="canv-' + inputId + '" width="480" height="640" style="display:none;"></canvas>' +
                '<button type="button" id="btn-snap-' + inputId + '" class="btn-webcam btn-green btn-webcam-snap">Tirar Foto 3x4</button>' +
            '</div>';

        // --- DIV DE PREVIEW (MANTIDA FORA DO UIWRAPPER) ---
        var previewDiv = document.createElement('div');
        previewDiv.id = 'prev-' + inputId;
        previewDiv.className = 'webcam-preview';

        btnStart.parentNode.appendChild(uiWrapper);
        btnStart.parentNode.appendChild(previewDiv);

        var video = document.getElementById('vid-' + inputId);
        var canvas = document.getElementById('canv-' + inputId);
        var selectCam = document.getElementById('select-cam-' + inputId);
        var btnSnap = document.getElementById('btn-snap-' + inputId);

        var stream = null;
        var currentPreviewUrl = null;

        function stopCamera() {
            if (stream) {
                stream.getTracks().forEach(function (t) { t.stop(); });
                stream = null;
            }
            video.srcObject = null;
            uiWrapper.style.display = 'none';
            btnStart.innerText = 'Abrir Câmera';
            btnStart.classList.remove('btn-webcam-danger');
            btnStart.classList.add('btn-green');
        }

        function startCamera(deviceId) {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Acesso à câmera indisponível. Verifique se o sistema está sendo acessado via HTTPS.');
                return;
            }

            if (stream) {
                stream.getTracks().forEach(function (t) { t.stop(); });
            }

            var constraints = {
                video: deviceId
                    ? { deviceId: { exact: deviceId } }
                    : { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }
            };

            navigator.mediaDevices.getUserMedia(constraints)
                .then(function (s) {
                    stream = s;
                    video.srcObject = s;
                    uiWrapper.style.display = 'block';
                    btnStart.innerText = 'Fechar Câmera';
                    btnStart.classList.remove('btn-green');
                    btnStart.classList.add('btn-webcam-danger');
                    populateCameraList(deviceId);
                })
                .catch(function (err) {
                    var msg = 'Erro ao acessar a câmera.';
                    if (err.name === 'NotAllowedError') {
                        msg = 'Permissão para usar a câmera foi negada pelo navegador.';
                    } else if (err.name === 'NotFoundError') {
                        msg = 'Nenhuma câmera foi encontrada neste dispositivo.';
                    } else if (err.name === 'NotReadableError') {
                        msg = 'A câmera está sendo usada por outro aplicativo.';
                    }
                    alert(msg + ' (' + err.name + ')');
                });
        }

        function populateCameraList(activeDeviceId) {
            if (!navigator.mediaDevices.enumerateDevices) return;

            navigator.mediaDevices.enumerateDevices().then(function (devices) {
                var videoDevices = devices.filter(function (d) { return d.kind === 'videoinput'; });
                if (videoDevices.length <= 1) {
                    selectCam.style.display = 'none';
                    return;
                }

                selectCam.innerHTML = '';
                videoDevices.forEach(function (device, idx) {
                    var opt = document.createElement('option');
                    opt.value = device.deviceId;
                    opt.text = device.label || ('Câmera ' + (idx + 1));
                    if (activeDeviceId && device.deviceId === activeDeviceId) {
                        opt.selected = true;
                    }
                    selectCam.appendChild(opt);
                });
                selectCam.style.display = 'block';
            });
        }

        selectCam.onchange = function () {
            if (this.value) startCamera(this.value);
        };

        btnStart.onclick = function (e) {
            e.preventDefault();
            if (stream) {
                stopCamera();
            } else {
                startCamera();
            }
        };

        // --- CAPTURA COM CORTE 3x4 UNIVERSAL (PAISAGEM E RETRATO) ---
        btnSnap.onclick = function () {
            var videoW = video.videoWidth;
            var videoH = video.videoHeight;

            if (!videoW || !videoH) {
                alert('Aguarde a câmera carregar antes de tirar a foto.');
                return;
            }

            var targetW = canvas.width;  // 480
            var targetH = canvas.height; // 640
            var targetAspect = targetW / targetH;
            var videoAspect = videoW / videoH;

            var sourceX = 0;
            var sourceY = 0;
            var sourceW = videoW;
            var sourceH = videoH;

            if (videoAspect > targetAspect) {
                sourceW = videoH * targetAspect;
                sourceX = (videoW - sourceW) / 2;
            } else {
                sourceH = videoW / targetAspect;
                sourceY = (videoH - sourceH) / 2;
            }

            var ctx = canvas.getContext('2d');
            ctx.clearRect(0, 0, targetW, targetH);
            ctx.drawImage(video, sourceX, sourceY, sourceW, sourceH, 0, 0, targetW, targetH);

            canvas.toBlob(function (blob) {
                if (!blob) return;

                var fileName = 'foto_3x4_' + Date.now() + '.jpg';
                var file = new File([blob], fileName, { type: 'image/jpeg', lastModified: Date.now() });
                var dt = new DataTransfer();
                dt.items.add(file);
                photoInput.files = dt.files;

                if (currentPreviewUrl) URL.revokeObjectURL(currentPreviewUrl);
                currentPreviewUrl = URL.createObjectURL(blob);

                previewDiv.innerHTML =
                    '<strong>Preview capturada:</strong><br>' +
                    '<img src="' + currentPreviewUrl + '" width="120" height="160" alt="Preview 3x4">' +
                    '<button type="button" id="btn-clear-' + inputId + '" class="btn-webcam btn-webcam-danger btn-webcam-clear">Remover foto</button>';

                document.getElementById('btn-clear-' + inputId).onclick = function () {
                    photoInput.value = '';
                    previewDiv.innerHTML = '';
                    if (currentPreviewUrl) {
                        URL.revokeObjectURL(currentPreviewUrl);
                        currentPreviewUrl = null;
                    }
                    photoInput.dispatchEvent(new Event('change', { bubbles: true }));
                };

                stopCamera();
                photoInput.dispatchEvent(new Event('change', { bubbles: true }));
            }, 'image/jpeg', 0.9);
        };

        window.addEventListener('beforeunload', stopCamera);
    }

    return { init: init };
})();