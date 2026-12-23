<?php

namespace App\Services;

use Aws\Signature\S3SignatureV4;

/**
 * Firma S3 v4 che include Content-Length tra gli header firmati.
 *
 * L'SDK di default esclude Content-Length dalla firma: un URL presigned per una
 * parte accetterebbe quindi un corpo di qualsiasi dimensione (fino a 5 GB per parte).
 * Firmandolo, R2 rifiuta con 403 ogni PUT la cui dimensione non è esattamente quella
 * attesa. Il browser imposta Content-Length da solo in base al corpo, quindi l'upload
 * legittimo non cambia.
 */
class LengthSigningS3SignatureV4 extends S3SignatureV4
{
    protected function getHeaderBlacklist()
    {
        $list = parent::getHeaderBlacklist();
        unset($list['content-length']);

        return $list;
    }
}
