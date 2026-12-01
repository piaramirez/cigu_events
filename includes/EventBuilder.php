<?php

/**
 * Constructor visual a 2 columnas
 *
 * @package CiguEvents
 * @author Área de Sistemas CIGU
 * @since 1.0.0
 *
 * @link https://developer.wordpress.org/reference/functions/wp_unslash/
 * @link https://developer.wordpress.org/reference/functions/current_user_can/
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
    # Se notificará al resposable del área que hay una post pendiente para que la valide o rechaze
    private const OPTION_ADMIN_EMAIL = 'cigu_events_fixed_admin_email';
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

    /**
     * Obtiene el correo fijo configurado para noificaciones de aprobaciones.
     *
     * @return string
     */
    public function getFixedAdminEmail(): string
    {
        $saved = get_option(self::OPTION_ADMIN_EMAIL, '');
        if (is_string($saved) && is_email($saved)) {
            return $saved;
        }

        $fallback = get_option('admin_email', 'sistemas_cigu@unam.mx');
        return is_string($fallback) ? $fallback : 'sistemas_cigu@unam.mx';
    }

    /**
     * Procesar el guardado de los eventos
     * Borrador, Pendiete, Aprobado o Rechazado
     *
     * @return void
     */
    public function handleFormSubmission(): void
    {
        if (!isset($_POST['cigu_builder_nonce'])) {
            return;
        }
        $nonce = sanitize_text_field((string) wp_unslash($_POST['cigu_builder_nonce']));

        if (!wp_verify_nonce($nonce, 'cigu_save_builder_event')) {
            return;
        }

        if (!current_user_can('edit_posts')) {
            return;
        }

        $eventId = isset($_POST['event_id']) ?  absint($_POST['event_id']) : 0;
        $action = isset($_POST['cigu_submit_action'])
            ? sanitize_text_field((string) wp_unslash($_POST['cigu_submit_action']))
            : 'draft';

        // En caso de ser guarda el correo fijo
        if (isset($_POST['fixed_admin_email']) && current_user_can('manage_options')) {
            $newEmail = sanitize_email((string) wp_unslash($_POST['fixed_admin_email']));
            if (is_email($newEmail)) {
                update_option(self::OPTION_ADMIN_EMAIL, $newEmail);
            }
        }

        // Solo administradores pueden aprobar o rechazar
        if (in_array($action, ['approve', 'reject'], true) && !current_user_can('manage_options')) {
            $action = 'send_review';
        }
        $statusMap = [
            'draft'       => 'draft',
            'send_review' => 'pending',
            'approve'     => 'publish',
            'reject'      => 'cigu_rejected',
        ];

        $newStatus  = $statusMap[$action] ?? 'draft';

        $title = isset($_POST['ev_title'])
            ? sanitize_text_field((string) wp_unslash($_POST['ev_title']))
            : 'Evento sin título';

        $desc  = isset($_POST['ev_desc'])
            ? wp_kses_post((string) wp_unslash($_POST['ev_desc']))
            : '';

        $postData = [
            'post_title'   => '' !== $title ? $title : 'Evento sin título',
            'post_content' => $desc,
            'post_excerpt' => wp_trim_words(wp_strip_all_tags($desc), 25, '...'),
            'post_type'    => 'tribe_events',
            'post_status'  => $newStatus,
        ];
        if ($eventId > 0) {
            $postData['ID'] = $eventId;
            $savedId        = wp_update_post($postData);
        } else {
            $savedId = wp_insert_post($postData);
        }

        if ($savedId <= 0) {
            return;
        }

        $startDateTime = $this->saveEventMeta($savedId);

        // Si se envió a revisión, notificar al correo fijo de la administradora
        if ('pending' === $newStatus) {
            $this->notifyPendingEvent($savedId, $title, $startDateTime);
        }

        $redirectUrl = admin_url(
            'edit.php?post_type=tribe_events&page=cigu-events-builder&event_id='
            . $savedId . '&saved=1'
        );
        wp_safe_redirect($redirectUrl);
        exit;
    }

    /**
     * Guarda los metadatos de fecha, lugar, participantes, url, e imagenes del evento
     *
     * @param int $eventId del evento guardado
     * @return string Fecha y hora formateada
     */
    public function saveEventMeta(int $eventId): string
    {
        $dd = isset($_POST['ev_dd']) && absint($_POST['ev_dd']) > 0
            ? str_pad((string) absint($_POST['ev_dd']), 2, '0', STR_PAD_LEFT)
            : gmdate('d');
        $mm = isset($_POST['ev_mm']) && absint($_POST['ev_mm']) > 0
            ? str_pad((string) absint($_POST['ev_mm']), 2, '0', STR_PAD_LEFT)
            : gmdate('m');
        $yyyy = isset($_POST['ev_yyyy']) && absint($_POST['ev_yyyy']) > 0
            ? (string) absint($_POST['ev_yyyy'])
            : gmdate('Y');
        $time = isset($_POST['ev_time']) && '' !== $_POST['ev_time']
            ? sanitize_text_field((string) wp_unslash($_POST['ev_time']))
            : '10:00';

        $timeFull       = 5 === strlen($time) ? $time . ':00' : $time;
        $startDateTime  = "{$yyyy}--{$mm}--{$dd} {$timeFull}";
        update_post_meta($eventId, '_EventStartDate', $startDateTime);

        //Usar existente o cerar tribe_venue
        $venueRaw =  isset($_POST['ev_venue_id'])
            ? sanitize_text_field((string) wp_unslash($_POST['ev_venue_id']))
            : '';
        if ('__new__' === $venueRaw && !empty($_POST['ev_new_venue'])) {
            $newVenueName = sanitize_text_field((string) wp_unslash($_POST['ev_new_venue']));
            $newVenueId   = wp_insert_post(
                [
                    'post_title'  => $newVenueName,
                    'post_type'   => 'tribe_venue',
                    'post_status' => 'publish',
                ]
            );
            if ($newVenueId > 0) {
                update_post_meta($eventId, '_EventVenueID', $newVenueId);
            }
        } elseif (absint($venueRaw) > 0) {
            update_post_meta($eventId, '_EventVenueID', absint($venueRaw));
        }
        // Usar existe o crear un trie_organizer
        $orgRaw = isset($_POST['ev_organizer_id'])
            ? sanitize_text_field((string) wp_unslash($_POST['ev_organizer_id']))
            : '';
        if ('__new__' === $orgRaw && !empty($_POST['ev_new_organizer'])) {
            $newOrgName = sanitize_text_field((string) wp_unslash($_POST['ev_new_organizer']));
            $newOrgId   = wp_insert_post(
                [
                    'post_title'  => $newOrgName,
                    'post_type'   => 'tribe_organizer',
                    'post_status' => 'publish',
                ]
            );
            if ($newOrgId > 0) {
                update_post_meta($eventId, '_EventOrganizerID', $newOrgId);
            }
        } elseif (absint($orgRaw) > 0) {
            update_post_meta($eventId, '_EventOrganizerID', absint($orgRaw));
        }

        if (isset($_POST['ev_url'])) {
            $url = esc_url_raw((string) wp_unslash($_POST['ev_url']));
            update_post_meta($eventId, '_EventURL', $url);
        }

        if (!empty($_POST['ev_image_id'])) {
            set_post_thumbnail($eventId, absint($_POST['ev_image_id']));
        }

        return $startDateTime;
    }

    /**
     * Envia correo de aviso a la administrador fija cuando un evento está pendiente
     *
     * @param int       $eventId    Id del evento
     * @param string    $title       Título del evento
     * @param string    $startDate  Fecha y hora de inicio
     * @return void
     */
    private function notifyPendingEvent(int $eventId, string $title, string $startDate): void
    {
        $to         = $this->getFixedAdminEmail();
        $creator    = wp_get_current_user()->display_name;
        $url        =  admin_url(
            'edit.php?post_type=tribe_events&page=cigu-events-builder&event_id=' . $eventId
        );
        $subject = sprintf('[CIGU Eventos] Nuevo evento pendiente: %s', $title);
        $message = sprintf(
            "Hola Administradora,\n\n%s ha creado el evento \"%s\" para la fecha %s.\n\n"
            . "Revisa la vista previa y aprueba o rechaza el evento aquí:\n%s",
            $creator,
            $title,
            $startDate,
            $url
        );

        wp_mail($to, $subject, $message);
    }
}
