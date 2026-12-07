Respostas reais do `POST https://dev.vdocipher.com/api/videos/{videoID}/otp`,
capturadas em 2026-12-07 (doc: https://www.vdocipher.com/docs/server/playbackauth/otp).

- `otp.json`: 200, um vídeo do Academy (`ttl` 300). Os valores de `otp` e
  `playbackInfo` foram mascarados (mesmo tamanho, 64 caracteres): são
  credenciais do vídeo.
- `otp-invalid-video.json`: 400, um id de vídeo que não existe.
