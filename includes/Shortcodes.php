<?php

/**
 * Registro del shortcode que usaremos para renderizar los eventos en la parte del front, en la sección correspondiente
 *
 * @package  CiguEvents
 * @author   Área de sistemas CIGU
 * @since    1.0.0
 */

declare(strict_types=1);

namespace CiguEvents;

use WP_Query;

/**
 * Gestiona la consulta y renderiza el html en la secci´ón correspondiente
 */

class Shortcodes
{
    /**
     * Registra los shortcode del plugin en wordpress
     *
     * @return void
     */
    public function register(): void
    {
        add_shortcode('cigu_eventos', [$this, 'renderEventos']);
    }
    /**
     * Renderizar la cuadrícula de tarjetas aprovadas
     *
     * @param array<string, mixed>|string $atts Atributos del short code
     * @return string HTML resultant
     */
    public function renderEventos($atts = []): string
    {
        $rawAtts = is_array($atts) ? $atts : [];
        $parsed  = shortcode_atts(
            [
               'limit'     => 3,
               'categoria' => '',
            ],
            $rawAtts,
            'cigu_eventos'
        );
        $args = [
           'post_type'      => 'tribe_events',
           'post_status'    => 'publish',
           'posts_per_page' => absint($parsed['limit']),
           'meta_key'       => '_EventStartDate',
           'orderby'        => 'meta_value',
           'order'          => 'DESC',
        ];
        $categoria = sanitize_text_field((string) $parsed['categoria']);
        if ('' !== $categoria) {
            $args['tax_query'] = [
                [
                    'taxonomy' => 'tribe_events_cat',
                    'field'    => 'slug',
                    'terms'    => $categoria,
                ],
            ];
        }
        $query = new WP_Query($args);
        if (!$query->have_posts()) {
            return '<p style="text-align:center;">No hay eventos disponibles por el momento.</p>';
        }
        ob_start();
        echo '<div class="events-container">';
        while ($query->have_posts()) {
            $query->the_post();
            $postId = (int) get_the_ID();
            $this->renderEventCard($postId);
        }
        echo '</div>';
        wp_reset_postdata();
        return (string) ob_get_clean();
    }
    /**
     * Imprime una tarjeta individual .event-card
     *
     * @param int $postId ID del evento.
     * @return void
     */
    private function renderEventCard(int $postId): void
    {
        $startDate   = get_post_meta($postId, '_EventStartDate', true);
        $durationSec = (int) get_post_meta($postId, '_EventDuration', true);
        $eventUrl    = get_post_meta($postId, '_EventURL', true);
        $venueId     = (int) get_post_meta($postId, '_EventVenueID', true);
        $orgId       = (int) get_post_meta($postId, '_EventOrganizerID', true);
        $timestamp = (is_string($startDate) && '' !== $startDate) ? strtotime($startDate) : false;
        $fechaHora = false !== $timestamp ? date_i18n('j M Y | g:i A', $timestamp) : get_the_date('j M Y', $postId);
        $lugar   = $venueId > 0 ? get_the_title($venueId) : '';
        $ponente = $orgId > 0 ? get_the_title($orgId) : '';
        $duracion = '';
        if ($durationSec > 0) {
            $horas    = round($durationSec / 3600, 1);
            $duracion = $horas . (1.0 === $horas ? ' hora' : ' horas');
        }
        $rawContent = (string) get_post_field('post_content', $postId);
        $resumen    = has_excerpt($postId)
            ? get_the_excerpt($postId)
            : wp_trim_words(wp_strip_all_tags($rawContent), 22, '...');
        $permalink = get_permalink($postId);
        $enlace    = (is_string($eventUrl) && '' !== $eventUrl)
            ? $eventUrl
            : (is_string($permalink) ? $permalink : '#');
        ?>
        <div class="event-card">
            <div class="event-date">
                <i class="far fa-calendar-alt" aria-hidden="true"></i> <?php echo esc_html((string) $fechaHora); ?>
            </div>
            <div class="event-content">
                <h3><?php echo esc_html(get_the_title($postId)); ?></h3>
                <div class="event-meta">
                    <?php if ('' !== $lugar) : ?>
                        <div>
                            <i class="fas fa-map-marker-alt" aria-hidden="true"></i>
                            <?php echo esc_html($lugar); ?>
                        </div>
                    <?php endif; ?>
                    <?php if ('' !== $ponente) : ?>
                        <div>
                            <i class="fas fa-user" aria-hidden="true"></i>
                            <?php echo esc_html($ponente); ?>
                        </div>
                    <?php endif; ?>
                    <?php if ('' !== $duracion) : ?>
                        <div>
                            <i class="fas fa-clock" aria-hidden="true"></i>
                            <?php echo esc_html('Duración: ' . $duracion); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <p><?php echo esc_html($resumen); ?></p>
                <a href="<?php echo esc_url($enlace); ?>" class="event-link">
                    Más información <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </div>
        <?php
    }
}

