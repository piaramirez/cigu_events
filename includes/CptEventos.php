<?php

/**
 * Registro de Custom post type (eventos, lugares y participantes)
 *
 * @package CiguEvents
 * @author Área de Sistemas CIGU
 * @since 1.0.0
 */

declare(strict_types=1);

namespace CiguEvents;

//Es como un "paquete" con los datos de un post que WordPress te entrega para que trabajes cómodo.
use WP_Post;

/**
 * Gestiona el registro de los CPTs (custom post type o tipo de contenido persoalziado)
 * compatibles con la BD histórica y las columna de listados
 */
class CptEventos
{
    /**
     * Registra los hooks de wordpress para poder incializar los CPTs y columnas
     *
     * @return void
     */
    public function register(): void
    {
        add_action('init', [$this, 'initCpts']);
        add_filter('manage_tribe_events_posts_columns', [$this, 'addCustomColumns']);
        add_action('manage_tribe_events_posts_custom_column', [$this, 'fillCustomColumns'], 10, 2);
        add_filter('post_row_actions', [$this, 'addBuilderRowAction'], 10, 2);
    }
    /**
     * Registra los tipos de contenido 'tribute_events', 'tibute_venue', 'tribute_organizador' y el estado de rechazado
     *
     * @return void
     */
    public function initCpts(): void
    {
        register_post_type(
            'tribe_events',
            [
                'labels' => [
                    'name'          => __('Eventos Cigu', 'cigu-events'),
                    'singular_name' => __('Evento', 'cigu-events'),
                    'menu_name'     => __('Evento CIGU', 'cigu-events'),
                    'all_items'     => __('Todos los Eventos', 'cigu-events'),
                    'add_new'       => __('Añadir Evento', 'cigu-events'),
                    'add_new_item'  => __('Añadir Nuevo Evetno', 'cigu-events'),
                    'edit_items'    => __('Editar eventos' . 'cigu-events'),
                    'search_items'  => __('Buscar Eventos', 'cigu-events'),
                    'not_found'     => __('No se pudo encontrar', 'cigu-events'),
                ],
                'public'        => true,
                'has_archive'   => true,
                'menu_position' => 5,
                'menu_icons'    => 'dashicons-calendar-alt',
                'supports'      => ['title', 'editor', 'excerpt', 'thumbnail', 'author'],
                'rewrite'       => ['slug' => 'evento'],
                'show_in_rest'  => true,

            ]
        );

        register_post_type(
            'tribe_organizer',
            [
                'labels' => [
                    'name'          => __('Participaciones / Ponentes', 'cigu-events'),
                    'singular_name' => __('Participante', 'cigu-events'),
                ],
                'public'        => false,
                'show_ui'       => true,
                'show_in_menu' => 'edit.php?post_type=tribe_events',
                'supports'     => ['title'],
            ]
        );

        register_taxonomy(
            'tribe_events_cat',
            'tribe_events',
            [
                'labels' => [
                    'name'          => __('Categoría del evento', 'cigu-events'),
                    'singular_name' => __('Categría', 'cigu-events'),
                ],
                'hierarchical'      => true,
                'show_admin_column' => true,
                'show_in_rest'      => true,
                'rewrite'           => ['slug' => 'eventos-categoria'],

            ]
        );

        register_post_status(
            'cigu_rejected',
            [
                'label'                     => _x('Rechazado', 'post status', 'cigu-events'),
                'public'                    => false,
                'exclude_from_search'       => true,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                'label_count'               => _n_noop(
                    'Rechazados <span class="count">(%s)</span>',
                    'Rechazados <span class="count">(%s)</span>',
                    'cigu-events'
                ),
            ]
        );
    }

    /**
     * Define las columnaas personalizadas en el listado de todos los eventos:
     *
     * @param array<string, string> $columns Columnas por defecto de WP
     * @return array <string, string> Columnas personalizadas
     */
    public function addCustomColumns(array $columns): array
    {
        return[
            'cb' => $columns['cb'] ?? '',
            'title'             => __('Título del evento', 'cigu-events'),
            'cigu_events_date'  => __('Fecha y hora', 'cigu-events'),
            'cugu_venue'        => __('Lugar o sede', 'cigu-events'),
            'cigu_organizer'    => __('Participa', 'cigu-events'),
            'author'            => __('Creado por', 'cigu-events'),
            'date'              => $columns['date'] ?? __('Fecha', 'cigu-events'),
        ];
    }

    /**
     * Imprime el contenido de cada columna personalizada leyendo los metadaos migrados.
     *
     * @param string $column Identificador de la columna
     * @param int $postId Id evento actual
     * @return void
     */
    public function fillCustomColumns(string $column, int $postId): void
    {
        if ('cigu_event_date' === $column) {
            $start =  get_post_meta($postId, '_EventStartDate', true);
            if (is_string($start) && '' !== $start) {
                $timestamp = strtotime($start);
                $formatted = false !== $timestamp ? date_i18n('d M Y - H:i', $timestamp) : $start;
                echo '<strong>' . esc_html($formatted) . ' hrs</strong>';
            } else {
                echo '—';
            }
        } elseif ('cigu_venue' === $column) {
            $venueId = (int) get_post_meta($postId, '_EventVenueID', true);
            echo $venueId > 0 ? esc_html(get_the_title($venueId)) : '—';
        } elseif ('cigu_organizer' === $column) {
            $orgId = (int) get_post_meta($postId, '_EventOrganizerID', true);
            echo $orgId > 0 ? esc_html(get_the_title($orgId)) : '—';
        }
    }

    /**
     * Agrega el enlace rápido para abrir cualquier evento en el Constructor Visual 
     *
     * @param array<string, string> $actions Acciones de la fila.
     * @param WP_Post               $post    Instancia del evento.
     * @return array<string, string>
     */
    public function addBuilderRowAction(array $actions, WP_Post $post): array
    {
        if ('tribe_events' === $post->post_type) {
            $url = admin_url('edit.php?post_type=tribe_events&page=cigu-events-builder&event_id=' . $post->ID);
            $actions['cigu_builder'] = sprintf(
                '<a href="%s" style="font-weight:700;color:#312658;">%s</a>',
                esc_url($url),
                esc_html__('✨ Abrir en Builder Visual', 'cigu-events')
            );
        }
        return $actions;
    }
}
