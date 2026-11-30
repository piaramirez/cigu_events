<?php

/**
 * Plugin Name:     CIGU Eventos
 * Plugin URI:      https://coordinaciongenero.unam.mx
 * Description:     Plugin de gestión de eventos con Live Preview para la CIGU  que reemplazará a Event Calendar
 * Version:         1.0.0
 * Author:          Área de Sistemas CIGU
 * Text Domain:     cigu-events
 *
 * @package           CiguEvents
 */

declare(strict_types=1);

namespace CiguEvents;

if (!defined('ABSPATH')) {
    exit;
}
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}
