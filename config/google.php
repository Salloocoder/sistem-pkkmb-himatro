<?php
// config/google.php
define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: '716275430730-ghofvl365lqv11e9nfi9fqb0ltj54t4p.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: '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');
define('GOOGLE_REDIRECT_URI', getenv('GOOGLE_REDIRECT_URI') ?: 'http://localhost/pkkmb/google_callback.php');