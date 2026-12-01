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

    /**
     * Extrae los datos de un evento existente o devuelve los valores iniciales en Borrador.
     *
     * @param int $eventId ID del evento.
     * @return array<string, mixed>
    */
    private function getEventData(int $eventId): array
    {
        $data = [
            'title'       => '',
            'desc'        => '',
            'statusKey'   => 'draft',
            'statusLabel' => 'Borrador',
            'creatorName' => wp_get_current_user()->display_name,
            'dd'          => '',
            'mm'          => '',
            'yyyy'        => '',
            'time'        => '',
            'venueId'     => 0,
            'organizerId' => 0,
            'eventUrl'    => '',
            'imageId'     => 0,
            'imageUrl'    => '',
        ];

        if ($eventId <= 0) {
            return $data;
        }

        $post = get_post($eventId);
        if (!$post instanceof WP_Post || 'tribe_events' !== $post->post_type) {
            return $data;
        }

        $statusLabels = [
            'draft'         => 'Borrador',
            'pending'       => 'Pendiente',
            'publish'       => 'Aprobado',
            'cigu_rejected' => 'Rechazado',
        ];

        $author              = get_userdata((int) $post->post_author);
        $data['title']       = $post->post_title;
        $data['desc']        = $post->post_content;
        $data['statusKey']   = $post->post_status;
        $data['statusLabel'] = $statusLabels[$post->post_status] ?? $post->post_status;
        $data['creatorName'] = false !== $author ? $author->display_name : $data['creatorName'];

        $startDate = get_post_meta($eventId, '_EventStartDate', true);
        if (is_string($startDate) && '' !== $startDate) {
            $ts = strtotime($startDate);
            if (false !== $ts) {
                $data['dd']   = gmdate('d', $ts);
                $data['mm']   = gmdate('m', $ts);
                $data['yyyy'] = gmdate('Y', $ts);
                $data['time'] = gmdate('H:i', $ts);
            }
        }

        $data['venueId']     = (int) get_post_meta($eventId, '_EventVenueID', true);
        $data['organizerId'] = (int) get_post_meta($eventId, '_EventOrganizerID', true);
        $rawUrl              = get_post_meta($eventId, '_EventURL', true);
        $data['eventUrl']    = is_string($rawUrl) ? $rawUrl : '';
        $data['imageId']     = (int) get_post_thumbnail_id($eventId);
        $imgUrl              = $data['imageId'] > 0
            ? wp_get_attachment_image_url($data['imageId'], 'large')
            : false;
        $data['imageUrl']    = is_string($imgUrl) ? $imgUrl : '';

        return $data;
    }
     /**
     * Renderiza la pantalla completa del Constructor Visual
     *
     * @return void
     */
    public function renderBuilderPage(): void
    {
        $eventId    = isset($_GET['event_id']) ? absint($_GET['event_id']) : 0;
        $ev         = $this->getEventData($eventId);
        $fixedEmail = $this->getFixedAdminEmail();
        $isAdmin    = current_user_can('manage_options');

        $venues = get_posts(
            [
                'post_type'      => 'tribe_venue',
                'posts_per_page' => 250,
                'post_status'    => ['publish', 'draft'],
                'orderby'        => 'title',
                'order'          => 'ASC',
            ]
        );

        $organizers = get_posts(
            [
                'post_type'      => 'tribe_organizer',
                'posts_per_page' => 250,
                'post_status'    => ['publish', 'draft'],
                'orderby'        => 'title',
                'order'          => 'ASC',
            ]
        );

        $bgStyle = '' !== $ev['imageUrl']
            ? 'background-image:url(' . esc_url((string) $ev['imageUrl']) . ');'
            : '';
        ?>
        <div class="wrap cigu-builder-wrap">
            <?php if (isset($_GET['saved'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>
                        <strong>¡Evento guardado correctamente!</strong>
                        Estado actual: <?php echo esc_html((string) $ev['statusLabel']); ?>.
                    </p>
                </div>
            <?php endif; ?>

            <div class="cigu-builder-layout">
                <!-- LIVE PREVIEW -->
                <div class="cigu-preview-column">
                    <div class="cigu-preview-card">
                        <button type="button" class="cigu-preview-heart" aria-label="Destacado">
                            <span class="dashicons dashicons-heart"></span>
                        </button>

                        <div
                            class="cigu-preview-image"
                            id="previewImageBox"
                            style="<?php echo esc_attr($bgStyle); ?>"
                        >
                            <?php if ('' === $ev['imageUrl']) : ?>
                                <div class="cigu-preview-placeholder" id="previewPlaceholder">
                                    <span class="dashicons dashicons-format-image"></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="cigu-preview-body">
                            <div class="cigu-preview-date" id="previewDate">
                                DD/MM/YYYY | --:-- hrs
                            </div>
                            <h3 class="cigu-preview-title" id="previewTitle">
                                ¿Cómo se llama el evento?
                            </h3>
                            <div class="cigu-preview-meta">
                                <p>
                                    <strong> Lugar:</strong>
                                    <span id="previewVenue">Por definir</span>
                                </p>
                                <p>
                                    <strong> Participa:</strong>
                                    <span id="previewOrganizer">Por definir</span>
                                </p>
                            </div>
                            <p class="cigu-preview-desc" id="previewDesc">
                                Cuéntanos sobre el evento...
                            </p>
                            <a href="#" class="cigu-preview-link" id="previewUrl" target="_blank">
                                Más información →
                            </a>
                        </div>
                    </div>
                </div>

                <!--  FORMULARIO CREA EL EVENTO -->
                <div class="cigu-form-column">
                    <form method="post" action="" id="ciguBuilderForm">
                        <?php wp_nonce_field('cigu_save_builder_event', 'cigu_builder_nonce'); ?>
                        <input
                            type="hidden"
                            name="event_id"
                            value="<?php echo esc_attr((string) $eventId); ?>"
                        >
                        <input
                            type="hidden"
                            name="cigu_submit_action"
                            id="ciguSubmitAction"
                            value="draft"
                        >
                        <input
                            type="hidden"
                            name="ev_image_id"
                            id="evImageId"
                            value="<?php echo esc_attr((string) $ev['imageId']); ?>"
                        >

                        <div class="cigu-form-header">
                            <h2>Crea el evento:</h2>
                            <div class="cigu-creator-info">
                                <span class="cigu-creator-name">
                                    <?php echo esc_html((string) $ev['creatorName']); ?>
                                </span>
                                <span
                                    class="cigu-status-badge status-<?php echo esc_attr((string) $ev['statusKey']); ?>"
                                >
                                    <?php echo esc_html((string) $ev['statusLabel']); ?>
                                </span>
                            </div>
                        </div>

                        <!--DATOS PRINCIPALES -->
                        <div class="cigu-field-group">
                            <label for="evTitle">Título:</label>
                            <input
                                type="text"
                                id="evTitle"
                                name="ev_title"
                                value="<?php echo esc_attr((string) $ev['title']); ?>"
                                placeholder="¿Cómo se llama el evento?"
                                required
                            >
                        </div>

                        <div class="cigu-row-2col">
                            <div class="cigu-field-group">
                                <label>¿Qué día es?</label>
                                <div class="cigu-date-inputs">
                                    <input
                                        type="number"
                                        id="evDd"
                                        name="ev_dd"
                                        value="<?php echo esc_attr((string) $ev['dd']); ?>"
                                        placeholder="DD"
                                        min="1"
                                        max="31"
                                    >
                                    <input
                                        type="number"
                                        id="evMm"
                                        name="ev_mm"
                                        value="<?php echo esc_attr((string) $ev['mm']); ?>"
                                        placeholder="MM"
                                        min="1"
                                        max="12"
                                    >
                                    <input
                                        type="number"
                                        id="evYyyy"
                                        name="ev_yyyy"
                                        value="<?php echo esc_attr((string) $ev['yyyy']); ?>"
                                        placeholder="YYYY"
                                        min="2020"
                                        max="2035"
                                    >
                                </div>
                            </div>

                            <div class="cigu-field-group">
                                <label for="evVenue">¿Dónde será?</label>
                                <select id="evVenue" name="ev_venue_id">
                                    <option value="">Elige un Lugar</option>
                                    <option value="__new__"> Agregar nuevo lugar...</option>
                                    <?php foreach ($venues as $venue) : ?>
                                    <option
                                        value="<?php echo esc_attr((string) $venue->ID); ?>"
                                        <?php selected((int) $ev['venueId'], $venue->ID); ?>
                                    >
                                        <?php echo esc_html($venue->post_title); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <input
                                    type="text"
                                    id="evNewVenue"
                                    name="ev_new_venue"
                                    class="cigu-new-inline"
                                    placeholder="Escribe el nombre del nuevo lugar"
                                    style="display:none;margin-top:6px;"
                                >
                            </div>
                        </div>

                        <div class="cigu-row-2col">
                            <div class="cigu-field-group">
                                <label for="evTime">¿Qué horario será?</label>
                                <input
                                    type="time"
                                    id="evTime"
                                    name="ev_time"
                                    value="<?php echo esc_attr((string) $ev['time']); ?>"
                                >
                            </div>

                            <div class="cigu-field-group">
                                <label for="evOrganizer">¿Quién participa?</label>
                                <select id="evOrganizer" name="ev_organizer_id">
                                    <option value="">Elige al creador</option>
                                    <option value="__new__"> Agregar nuevo participante...</option>
                                    <?php foreach ($organizers as $org) : ?>
                                        <option
                                            value="<?php echo esc_attr((string) $org->ID); ?>"
                                            <?php selected((int) $ev['organizerId'], $org->ID); ?>
                                        >
                                            <?php echo esc_html($org->post_title); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input
                                    type="text"
                                    id="evNewOrganizer"
                                    name="ev_new_organizer"
                                    class="cigu-new-inline"
                                    placeholder="Escribe el nombre del participante"
                                    style="display:none;margin-top:6px;"
                                >
                            </div>
                        </div>

                        <!-- DESPLEGAR DETALLES ADICIONALES -->
                        <button type="button" id="btnToggleStep2" class="cigu-btn-dark">
                            Crear (Continuar con URL, Imagen y Descripción) ↓
                        </button>

                        <!-- PASO 2 DESPLEGABLE -->
                        <div
                            id="ciguStep2Box"
                            class="cigu-step2-box <?php echo $eventId > 0 ? 'is-open' : ''; ?>"
                        >
                            <div class="cigu-row-url-img">
                                <div class="cigu-field-group" style="flex:1;">
                                    <label for="evUrl">¿Tiene URL?</label>
                                    <input
                                        type="url"
                                        id="evUrl"
                                        name="ev_url"
                                        value="<?php echo esc_attr((string) $ev['eventUrl']); ?>"
                                        placeholder="¿Cuál es? (https://...)"
                                    >
                                </div>
                                <div class="cigu-field-group">
                                    <label>Agrega una img</label>
                                    <button type="button" id="btnUploadImg" class="cigu-btn-img">
                                        Img
                                    </button>
                                </div>
                            </div>

                            <div class="cigu-field-group">
                                <label for="evDesc">Descripción:</label>
                                <textarea
                                    id="evDesc"
                                    name="ev_desc"
                                    rows="5"
                                    placeholder="Cuéntanos sobre el evento"
                                ><?php echo esc_textarea(wp_strip_all_tags((string) $ev['desc'])); ?></textarea>
                            </div>

                            <div class="cigu-actions-footer">
                                <button
                                    type="submit"
                                    class="cigu-btn-draft"
                                    data-action="draft"
                                >
                                    Guardar Borrador
                                </button>
                                <button
                                    type="submit"
                                    class="cigu-btn-dark"
                                    style="margin:0;"
                                    data-action="send_review"
                                >
                                    Crear y Notificar
                                </button>
                            </div>

                            <!-- AVISO Y ÁREA DE ADMINISTRADORA -->
                            <div class="cigu-notice-box">
                                <p>
                                    El evento se mantiene en <strong>Borrador / Pendiente</strong>
                                    hasta que es aceptado por la persona administradora.
                                </p>

                                <?php if ($isAdmin) : ?>
                                    <div class="cigu-field-group" style="margin-top:10px;">
                                        <label for="fixedAdminEmail">
                                            Correo fijo de notificación (Administradora):
                                        </label>
                                        <input
                                            type="email"
                                            id="fixedAdminEmail"
                                            name="fixed_admin_email"
                                            value="<?php echo esc_attr($fixedEmail); ?>"
                                        >
                                    </div>

                                    <div class="cigu-actions-footer" style="margin-top:10px;">
                                        <button
                                            type="submit"
                                            class="cigu-btn-reject"
                                            data-action="reject"
                                        >
                                            Rechazar Evento
                                        </button>
                                        <button
                                            type="submit"
                                            class="cigu-btn-approve"
                                            data-action="approve"
                                        >
                                            Aprobar y Publicar
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
