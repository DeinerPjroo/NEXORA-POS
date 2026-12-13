<?php

return ['qr_lifetime_seconds' => (int) env('NEXORA_CAPTURE_QR_SECONDS', 300), 'evidence_max_kb' => (int) env('PAYMENT_EVIDENCE_MAX_KB', 2048), 'evidence_max_pixels' => 8000000, 'evidence_max_edge' => 2400, 'capture_lifetime_seconds' => 900, 'capture_public_url' => env('NEXORA_CAPTURE_URL')];
