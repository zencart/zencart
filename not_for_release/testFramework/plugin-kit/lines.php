<?php
/**
 * Zen Cart versions the plugin test kit can run a plugin against. Each key is also the folder
 * under a plugin's tests/ that holds the tests for it. 2.1 is the oldest; nothing before it is run.
 *
 * ref: a branch or tag, or "latest-tag:vX.Y" for the highest vX.Y.N release tag.
 * php: the default PHP version of the runner image.
 */
return [
    '2.1' => ['ref' => 'latest-tag:v2.1', 'php' => '8.3'],
    '2.2' => ['ref' => 'latest-tag:v2.2', 'php' => '8.3'],
    '3.x' => ['ref' => 'master', 'php' => '8.3'],
];
