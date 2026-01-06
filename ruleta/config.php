<?php
// config.php

define('ADMIN_PIN', '1234');

define('STORAGE_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'storage');
define('SETTINGS_FILE', STORAGE_DIR . DIRECTORY_SEPARATOR . 'settings.json');
define('TURNS_COUNTER_FILE', STORAGE_DIR . DIRECTORY_SEPARATOR . 'turns_counter.json');

// asegurar carpeta storage
if (!is_dir(STORAGE_DIR)) {
  @mkdir(STORAGE_DIR, 0777, true);
}
