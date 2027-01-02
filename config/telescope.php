<?php

/*
 * Fase 13 — telescope NÃO é um pacote instalado na Alvora.
 *
 * A config antiga era órfã (do template inicial) e dava falsa sensação de
 * cobertura. Observabilidade atual: log diário com retenção + health
 * enxuto com contagem de failed_jobs. Instalar telescope é decisão separada
 * do Moacir; se um dia entrar, esta config volta a ser a do pacote.
 */

return [
    'enabled' => false,
];
