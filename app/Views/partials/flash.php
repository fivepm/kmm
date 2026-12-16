<?php

declare(strict_types=1);

/** @var array<int, array{type: string, message: string}> $flashes */
$flashesJson = json_encode(
    $flashes ?? [],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<script type="application/json" id="flash-data"><?= $flashesJson !== false ? $flashesJson : '[]' ?></script>
