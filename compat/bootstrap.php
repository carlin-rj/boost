<?php

if (! interface_exists(\Illuminate\Contracts\JsonSchema\JsonSchema::class)) {
    require_once __DIR__.'/contracts/JsonSchema/JsonSchema.php';
}
