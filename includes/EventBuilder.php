<?php

/**
 * Constructor visual a 2 columnas
 *
 * @package CiguEvents
 * @author Área de Sistemas CIGU
 * @since 1.0.0
 *
 */

declare(strict_types=1);

namespace CiguEvents;

use WP_Post;

/**
 * Constructor visual, el regisro y la parte dónde ira lo del live,
 * También gestinará la parte de crear eventos
 */
class EventBuilder
{
    /**
     * Registra el submenú, los assets de constructor y el manejador del formulario
     *
     * @return void
     */
    public function register(): void
    {
        add_action('admin_menu', [$this, 'registerMenus']);
        add_action('admin_init', [$this, 'handleFormSubmission']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }
    /**
     * Registrar la página crear eventos dentro del menu de Eventos CIGU
     *
     * @return void
     */
    public function registerMenus(): void
    {
        add_submenu_page(
            'edit.php?post_type=tribe_events',
            __('Crear el evento', 'cigu-events'),
            __('Crea el evento', 'cigu_events'),
            'edit_posts',
            'cigu-events-builder',
            [$this, 'renderBuilderPage']
        );
    }

    /**
     * Encola los estilos y scrips del constructo visual solo en la pantalla el plugin
     *
     * @param string $hook Identificador de la pantalla actual en wp-plugin
     * @return void
     */

    public function enqueueAssets(string $hook): void
    {
        if (false === strpos($hook, 'cigu-events') && 'tribe_events' !== get_post_type()) {
            return;
        }

        wp_enqueue_media();

        $basePath = dirname(__DIR__);
        $baseUrl  = plugin_dir_url($basePath . '/cigu_events.php');

        $cssPath = $basePath . '/assets/css/admin-builder.css';
        $cssVer  = file_exists($cssPath) ? (string) filemtime($cssPath) : '1.0.0';
        wp_enqueue_style(
            'cigu-builder-css',
            $baseUrl . 'assets/css/admin-builder.css',
            [],
            $cssVer
        );

        $jsPath = $basePath . '/assets/js/admin-builder.js';
        $jsVer  = file_exists($jsPath) ? (string) filemtime($jsPath) : '1.0.0';
        wp_enqueue_script(
            'cigu-builder-js',
            $baseUrl . 'assets/js/admin-builder.js',
            ['jquery'],
            $jsVer,
            true
        );
    }
}
