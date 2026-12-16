<?php
// PHP twin of the static homepage: same markup, links rewritten to the .php twins where they exist.
$html = file_get_contents(__DIR__ . '/index.html');
$twins = [
    'index.html' => 'index.php',
    'about.html' => 'about.php',
    'contact.html' => 'contact.php',
    'insights.html' => 'insights.php',
    'privacy.html' => 'privacy.php',
    'services.html' => 'services.php',
    'team.html' => 'team.php',
    'terms.html' => 'terms.php',
];
echo strtr($html, $twins);
