<?php
/*
Plugin Name: MGM Manager (Enhanced)
Description: Unified management for MGM Doctors & Clinics — refined clinic/doctor forms, responsive horizontal scroll widgets, and improved icon/layout styling.
Version: 2.6.6
Author: MGM Web Team
Text Domain: mgm-manager-enhanced
Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Minimum supported PHP version
 */
if ( version_compare( PHP_VERSION, '7.2', '<' ) ) {
    add_action( 'admin_notices', function() {
        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html__( 'MGM Manager (Enhanced) requires PHP 7.2+. Please upgrade your PHP version to activate the plugin.', 'mgm-manager-enhanced' )
        );
    } );
    return;
}

if ( ! class_exists( 'MGM_Manager_Enhanced' ) ) :

class MGM_Manager_Enhanced {
    private $doctor_cpt  = 'mgm_doctor';
    private $clinic_cpt  = 'mgm_clinic';
    private $taxonomy    = 'mgm_specialty';
    private $accent      = '#20B2AA';
    private $settings_option_key = 'mgm_manager_settings';
    private $settings    = [];
    private $clinic_page_slug = 'clinic-doctors';
    public  $version     = '2.6.6';
    private $clinic_apply_link_cache = null;

    const NONCE_SAVE_DOCTOR_META       = 'mgm_save_meta';
    const NONCE_DOCTOR_CLINIC         = 'mgm_doctor_clinic_nonce';
    const NONCE_SAVE_CLINIC_META      = 'mgm_save_clinic_meta';
    const NONCE_CLINIC_APPLY_ACTION   = 'mgm_clinic_apply_action';

    const MAX_SPECIALTIES_PER_CLINIC  = 6;

    public function __construct( $register_activation_hook = true ) {
    public function __construct() {
        $this->load_settings();

        add_action( 'init', [ $this, 'register_cpts_and_tax' ], 5 );
        add_action( 'init', [ $this, 'load_textdomain' ] );

        add_action( 'add_meta_boxes', [ $this, 'add_meta_boxes' ] );
        add_action( 'save_post', [ $this, 'save_meta' ], 10, 2 );

        // shortcodes
        add_shortcode( 'mgm_find_doctor', [ $this, 'shortcode_doctor_directory' ] );
        add_shortcode( 'mgm_find_doctor_list', [ $this, 'shortcode_doctor_list_view' ] );
        add_shortcode( 'mgm_doctors_scroll', [ $this, 'shortcode_doctors_horizontal_scroll' ] );

        add_shortcode( 'mgm_clinic_apply', [ $this, 'shortcode_clinic_apply' ] );
        add_shortcode( 'mgm_find_clinic', [ $this, 'shortcode_clinic_directory' ] );
        add_shortcode( 'mgm_clinic_doctors', [ $this, 'shortcode_clinic_doctors' ] );
        add_shortcode( 'mgm_clinic_page', [ $this, 'shortcode_clinic_page' ] );
        add_shortcode( 'mgm_clinics_scroll', [ $this, 'shortcode_clinics_horizontal_scroll' ] );
        add_shortcode( 'mgm_clinic_hero_carousel', [ $this, 'shortcode_clinic_hero_carousel' ] );

        add_action( 'admin_menu', [ $this, 'add_admin_submenus' ] );
        add_action( 'admin_action_mgm_doctor_approve', [ $this, 'admin_action_approve_doctor' ] );
        add_action( 'admin_action_mgm_clinic_approve', [ $this, 'admin_action_approve_clinic' ] );

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'widgets_init', [ $this, 'register_widgets' ] );

        add_action( 'admin_init', [ $this, 'ensure_doctor_list_page' ] );

        add_action( 'admin_post_mgm_control_save_settings', [ $this, 'handle_control_save_settings' ] );
        add_action( 'admin_post_mgm_control_add_clinic', [ $this, 'handle_control_add_clinic' ] );
        add_action( 'admin_post_mgm_control_update_clinic', [ $this, 'handle_control_update_clinic' ] );
        add_action( 'admin_post_mgm_control_delete_clinic', [ $this, 'handle_control_delete_clinic' ] );
        add_action( 'admin_post_mgm_control_approve_clinic', [ $this, 'handle_control_approve_clinic' ] );

        if ( $register_activation_hook ) {
            // Activation hook (register when plugin file is executed)
            register_activation_hook( __FILE__, [ __CLASS__, 'activate' ] );
        }
        // Activation hook (register when plugin file is executed)
        register_activation_hook( __FILE__, [ __CLASS__, 'activate' ] );
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'mgm-manager-enhanced', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }

    public static function activate() {
        $self = new self( false );
        $self->register_cpts_and_tax();
        flush_rewrite_rules();

        $pages = [
            'All Clinics'           => '[mgm_find_clinic]',
            'Find a Doctor'         => '[mgm_find_doctor]',
            'Find a Doctor List'    => '[mgm_find_doctor_list]',
            'Clinic Doctors'        => '[mgm_clinic_page]'
        ];
        foreach ( $pages as $title => $content ) {
            if ( ! get_page_by_title( $title, OBJECT, 'page' ) ) {
                wp_insert_post( [
                    'post_title'   => $title,
                    'post_name'    => sanitize_title( $title ),
                    'post_content' => $content,
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                ] );
            }
        }
    }

    public function register_cpts_and_tax() {
        $tax_labels = [
            'name'              => __( 'Specialties', 'mgm-manager-enhanced' ),
            'singular_name'     => __( 'Specialty', 'mgm-manager-enhanced' ),
            'search_items'      => __( 'Search Specialties', 'mgm-manager-enhanced' ),
            'all_items'         => __( 'All Specialties', 'mgm-manager-enhanced' ),
            'edit_item'         => __( 'Edit Specialty', 'mgm-manager-enhanced' ),
            'update_item'       => __( 'Update Specialty', 'mgm-manager-enhanced' ),
            'add_new_item'      => __( 'Add New Specialty', 'mgm-manager-enhanced' ),
            'new_item_name'     => __( 'New Specialty Name', 'mgm-manager-enhanced' ),
            'menu_name'         => __( 'Specialties', 'mgm-manager-enhanced' ),
        ];
        register_taxonomy( $this->taxonomy, [ $this->doctor_cpt, $this->clinic_cpt ], [
            'hierarchical'      => true,
            'labels'            => $tax_labels,
            'show_ui'           => true,
            'show_in_rest'      => true,
            'show_admin_column' => true,
            'rewrite'           => [ 'slug' => 'specialty', 'with_front' => false ],
        ] );

        $d_labels = [
            'name'               => __( 'Doctors', 'mgm-manager-enhanced' ),
            'singular_name'      => __( 'Doctor', 'mgm-manager-enhanced' ),
            'menu_name'          => __( 'Doctors', 'mgm-manager-enhanced' ),
            'name_admin_bar'     => __( 'Doctor', 'mgm-manager-enhanced' ),
            'add_new'            => __( 'Add Doctor', 'mgm-manager-enhanced' ),
            'add_new_item'       => __( 'Add Doctor', 'mgm-manager-enhanced' ),
            'edit_item'          => __( 'Edit Doctor', 'mgm-manager-enhanced' ),
            'new_item'           => __( 'New Doctor', 'mgm-manager-enhanced' ),
            'view_item'          => __( 'View Doctor', 'mgm-manager-enhanced' ),
            'search_items'       => __( 'Search Doctors', 'mgm-manager-enhanced' ),
            'not_found'          => __( 'No doctors found', 'mgm-manager-enhanced' ),
            'not_found_in_trash' => __( 'No doctors found in Trash', 'mgm-manager-enhanced' ),
        ];
        register_post_type( $this->doctor_cpt, [
            'labels'             => $d_labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'query_var'          => true,
            'rewrite'            => [ 'slug' => 'doctors', 'with_front' => false ],
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 5,
            'menu_icon'          => 'dashicons-businessperson',
            'supports'           => [ 'title', 'editor', 'thumbnail', 'excerpt' ],
        ] );

        $c_labels = [
            'name'               => __( 'Clinics', 'mgm-manager-enhanced' ),
            'singular_name'      => __( 'Clinic', 'mgm-manager-enhanced' ),
            'menu_name'          => __( 'Clinics', 'mgm-manager-enhanced' ),
            'name_admin_bar'     => __( 'Clinic', 'mgm-manager-enhanced' ),
            'add_new'            => __( 'Add Clinic', 'mgm-manager-enhanced' ),
            'add_new_item'       => __( 'Add Clinic', 'mgm-manager-enhanced' ),
            'edit_item'          => __( 'Edit Clinic', 'mgm-manager-enhanced' ),
            'new_item'           => __( 'New Clinic', 'mgm-manager-enhanced' ),
            'view_item'          => __( 'View Clinic', 'mgm-manager-enhanced' ),
            'search_items'       => __( 'Search Clinics', 'mgm-manager-enhanced' ),
            'not_found'          => __( 'No clinics found', 'mgm-manager-enhanced' ),
            'not_found_in_trash' => __( 'No clinics found in Trash', 'mgm-manager-enhanced' ),
        ];
        register_post_type( $this->clinic_cpt, [
            'labels'             => $c_labels,
            'public'             => true,
            'publicly_queryable' => true,
            'show_ui'            => true,
            'show_in_menu'       => true,
            'query_var'          => true,
            'rewrite'            => [ 'slug' => 'clinics', 'with_front' => false ],
            'capability_type'    => 'post',
            'has_archive'        => true,
            'hierarchical'       => false,
            'menu_position'      => 6,
            'menu_icon'          => 'dashicons-building',
            'supports'           => [ 'title', 'editor', 'thumbnail', 'excerpt' ],
        ] );

        add_image_size( 'mgm-clinic-hero', 280, 280, true );
        add_image_size( 'mgm-clinic-medium', 140, 140, true );
        add_image_size( 'mgm-clinic-small', 72, 72, true );
        add_image_size( 'mgm-doctor-medium', 300, 200, array( 'center', 'top' ) );
        add_image_size( 'mgm-doctor-thumb', 220, 140, array( 'center', 'top' ) );
    }

    /* ---------------------------
       Meta boxes & saving
       --------------------------- */

    public function add_meta_boxes() {
        add_meta_box( 'mgm_doctor_details', __( 'Doctor Details', 'mgm-manager-enhanced' ), [ $this, 'doctor_meta_box_cb' ], $this->doctor_cpt, 'normal', 'high' );
        add_meta_box( 'mgm_doctor_clinics', __( 'Assigned Clinics', 'mgm-manager-enhanced' ), [ $this, 'doctor_clinics_meta_box_cb' ], $this->doctor_cpt, 'side', 'default' );
        add_meta_box( 'mgm_clinic_details', __( 'Clinic Details', 'mgm-manager-enhanced' ), [ $this, 'clinic_meta_box_cb' ], $this->clinic_cpt, 'normal', 'high' );
    }

    public function doctor_meta_box_cb( $post ) {
        wp_nonce_field( self::NONCE_SAVE_DOCTOR_META, 'mgm_meta_nonce' );
        $clinic      = get_post_meta( $post->ID, '_mgm_clinic', true );
        $phone       = get_post_meta( $post->ID, '_mgm_phone', true );
        $email       = get_post_meta( $post->ID, '_mgm_email', true );
        $website     = get_post_meta( $post->ID, '_mgm_website', true );
        $location    = get_post_meta( $post->ID, '_mgm_location', true );
        $description = get_post_meta( $post->ID, '_mgm_description', true );

        $all_terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false ] );
        $current_terms = wp_get_post_terms( $post->ID, $this->taxonomy, ['fields'=>'ids'] );
        $current_term_id = ! empty( $current_terms ) ? intval( $current_terms[0] ) : '';
        ?>
        <p><label><?php esc_html_e( 'Clinic / Practice Name', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="text" name="mgm_clinic" value="<?php echo esc_attr( $clinic ); ?>" style="width:100%;"></p>

        <p style="display:flex;gap:8px;"><span style="flex:1;"><label><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="text" name="mgm_phone" value="<?php echo esc_attr( $phone ); ?>" style="width:100%;"></span>
            <span style="flex:1;"><label><?php esc_html_e( 'Email', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="email" name="mgm_email" value="<?php echo esc_attr( $email ); ?>" style="width:100%;"></span></p>

        <p><label><?php esc_html_e( 'Website (full URL)', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="url" name="mgm_website" value="<?php echo esc_attr( $website ); ?>" style="width:100%;"></p>

        <p><label><?php esc_html_e( 'Location / Address', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="text" name="mgm_location" value="<?php echo esc_attr( $location ); ?>" style="width:100%;"></p>

        <p><label><?php esc_html_e( 'Specialty (primary)', 'mgm-manager-enhanced' ); ?></label><br/>
            <select name="mgm_specialty_single" style="width:100%;padding:8px;border-radius:6px;border:1px solid #e9eef0;">
                <option value="__none"><?php esc_html_e( '— None —', 'mgm-manager-enhanced' ); ?></option>
                <?php if ( ! is_wp_error( $all_terms ) ) {
                    foreach ( $all_terms as $t ) {
                        printf( '<option value="%d" %s>%s</option>', intval( $t->term_id ), selected( $current_term_id, $t->term_id, false ), esc_html( $t->name ) );
                    }
                } ?>
                <option value="__other"><?php esc_html_e( 'Other (type below)', 'mgm-manager-enhanced' ); ?></option>
            </select>
            <input type="text" name="mgm_specialty_other" placeholder="<?php esc_attr_e( 'Type a single specialty if \'Other\' selected', 'mgm-manager-enhanced' ); ?>" style="width:100%;margin-top:8px;padding:8px;border-radius:6px;border:1px solid #e9eef0;display:none;">
        </p>

        <p><label><?php esc_html_e( 'Short Description', 'mgm-manager-enhanced' ); ?></label><br/>
            <textarea name="mgm_description" rows="4" style="width:100%;"><?php echo esc_textarea( $description ); ?></textarea>
            <small class="description"><?php esc_html_e( 'A short description shown in directories.', 'mgm-manager-enhanced' ); ?></small>
        </p>

        <p><strong><?php esc_html_e( 'Profile Photo / Logo', 'mgm-manager-enhanced' ); ?></strong><br/>
            <?php if ( has_post_thumbnail( $post->ID ) ) {
                echo get_the_post_thumbnail( $post->ID, [120,120] );
            } else {
                echo '<div style="height:80px;width:80px;background:#f4f6f9;border-radius:8px;display:inline-block;"></div>';
            } ?>
        </p>
        <p><label><?php esc_html_e( 'Replace image', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="file" name="mgm_replace_image" accept="image/*"></p>

        <script>
        (function(){
            var sel = document.querySelector('select[name="mgm_specialty_single"]');
            var other = document.querySelector('input[name="mgm_specialty_other"]');
            if (!sel || !other) return;
            function toggle(){ other.style.display = sel.value === '__other' ? '' : 'none'; }
            sel.addEventListener('change', toggle);
            toggle();
        })();
        </script>
        <?php
    }

    public function doctor_clinics_meta_box_cb( $post ) {
        wp_nonce_field( self::NONCE_DOCTOR_CLINIC, 'mgm_doctor_clinic_nonce_field' );
        $assigned = get_post_meta( $post->ID, '_mgm_clinic_ids', true );
        if ( ! is_array( $assigned ) ) $assigned = [];
        $clinics = get_posts( [
            'post_type'      => $this->clinic_cpt,
            'posts_per_page' => -1,
            'post_status'    => [ 'publish', 'draft' ],
            'orderby'        => 'title',
            'order'          => 'ASC',
        ] );
        echo '<p style="margin-bottom:6px;"><em>' . esc_html__( 'Select clinics where this doctor works', 'mgm-manager-enhanced' ) . '</em></p>';

        echo '<div style="max-height:220px;overflow:auto;padding:6px;border:1px solid #e9eef0;border-radius:6px;">';
        foreach ( $clinics as $c ) {
            $checked = in_array( $c->ID, $assigned, true ) ? 'checked' : '';
            printf(
                '<label style="display:block;padding:6px 4px;line-height:1.3;"><input type="checkbox" name="mgm_clinic_ids[]" value="%d" %s> %s</label>',
                intval( $c->ID ),
                $checked,
                esc_html( $c->post_title )
            );
        }
        echo '</div>';
    }

    private function render_control_center_shortcodes_tab() {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgm-control-card">
            <?php wp_nonce_field( 'mgm_control_save_settings' ); ?>
            <input type="hidden" name="action" value="mgm_control_save_settings" />
            <input type="hidden" name="return_tab" value="shortcodes" />

            <h2><?php esc_html_e( 'Clinic Application Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_heading" name="mgm_settings[clinic_apply_heading]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_clinic_apply_intro" name="mgm_settings[clinic_apply_intro]"><?php echo esc_textarea( $this->get_setting( 'clinic_apply_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Optional message displayed above the clinic application form. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_success"><?php esc_html_e( 'Success message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><textarea class="large-text" rows="3" id="mgm_setting_clinic_apply_success" name="mgm_settings[clinic_apply_success]"><?php echo esc_textarea( $this->get_setting( 'clinic_apply_success' ) ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_toast"><?php esc_html_e( 'Toast confirmation text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_toast" name="mgm_settings[clinic_apply_toast]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_toast' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_submit_label"><?php esc_html_e( 'Submit button label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_submit_label" name="mgm_settings[clinic_apply_submit_label]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_submit_label' ) ); ?>" /></td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Clinic Directory Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_heading" name="mgm_settings[clinic_directory_heading]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_clinic_directory_intro" name="mgm_settings[clinic_directory_intro]"><?php echo esc_textarea( $this->get_setting( 'clinic_directory_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_search_placeholder" name="mgm_settings[clinic_directory_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_all_specialties"><?php esc_html_e( 'All specialties label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_all_specialties" name="mgm_settings[clinic_directory_all_specialties]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_all_specialties' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_clinic_directory_no_results" name="mgm_settings[clinic_directory_no_results]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Shown when no clinics match the directory filters.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Doctor Directory Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_heading" name="mgm_settings[doctor_directory_heading]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_doctor_directory_intro" name="mgm_settings[doctor_directory_intro]"><?php echo esc_textarea( $this->get_setting( 'doctor_directory_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_search_placeholder" name="mgm_settings[doctor_directory_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_specialty_placeholder"><?php esc_html_e( 'Specialty filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_specialty_placeholder" name="mgm_settings[doctor_directory_specialty_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_specialty_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_clinic_placeholder"><?php esc_html_e( 'Clinic filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_clinic_placeholder" name="mgm_settings[doctor_directory_clinic_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_clinic_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_doctor_directory_no_results" name="mgm_settings[doctor_directory_no_results]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Shown when no doctors match the directory filters.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Doctor List Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_heading" name="mgm_settings[doctor_list_heading]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_doctor_list_intro" name="mgm_settings[doctor_list_intro]"><?php echo esc_textarea( $this->get_setting( 'doctor_list_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_search_placeholder" name="mgm_settings[doctor_list_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_specialty_placeholder"><?php esc_html_e( 'Specialty filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_specialty_placeholder" name="mgm_settings[doctor_list_specialty_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_specialty_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_clinic_placeholder"><?php esc_html_e( 'Clinic filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_clinic_placeholder" name="mgm_settings[doctor_list_clinic_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_clinic_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_doctor_list_no_results" name="mgm_settings[doctor_list_no_results]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Displayed when the doctor list shortcode has no matching entries.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Clinic Application Form Builder', 'mgm-manager-enhanced' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Add optional fields to the public clinic application form. Drag controls are not required — use the move buttons to reorder fields. Required fields must be completed before an application is submitted.', 'mgm-manager-enhanced' ); ?></p>
            <?php
            $form_fields = $this->get_setting( 'clinic_apply_form_fields' );
            if ( ! is_array( $form_fields ) ) {
                $form_fields = [];
            }
            $encoded_fields = wp_json_encode( $form_fields );
            ?>
            <input type="hidden" id="mgm_form_fields_json" name="mgm_settings[clinic_apply_form_fields]" value="<?php echo esc_attr( $encoded_fields ); ?>" />
            <div class="mgm-form-builder" id="mgm-form-builder" data-fields="<?php echo esc_attr( $encoded_fields ); ?>" data-empty="<?php echo esc_attr__( 'No custom fields yet — add your first field to collect extra clinic details.', 'mgm-manager-enhanced' ); ?>">
            </div>
            <p class="mgm-form-builder-add">
                <button type="button" class="button button-secondary" id="mgm-add-form-field">＋ <?php esc_html_e( 'Add field', 'mgm-manager-enhanced' ); ?></button>
            </p>
            <p class="description"><?php esc_html_e( 'Field keys are saved to the clinic draft as metadata so reviewers can see every response.', 'mgm-manager-enhanced' ); ?></p>

            <?php $core_fields = $this->get_clinic_apply_core_fields(); ?>
            <h3><?php esc_html_e( 'Core application fields', 'mgm-manager-enhanced' ); ?></h3>
            <p class="description"><?php esc_html_e( 'Adjust the built-in fields shown on the Join MGM clinic application. Update labels, helper text, button copy, and whether each section is required or visible.', 'mgm-manager-enhanced' ); ?></p>
            <div class="mgm-core-fields-grid">
                <?php $name_field = isset( $core_fields['name'] ) ? $core_fields['name'] : $this->get_clinic_apply_core_field_defaults()['name']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][label]" value="<?php echo esc_attr( $name_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][placeholder]" value="<?php echo esc_attr( $name_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][helper]" value="<?php echo esc_attr( $name_field['helper'] ); ?>" />
                    </label>
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][name][enabled]" value="1" />
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][name][required]" value="1" />
                    <p class="mgm-core-field-note"><?php esc_html_e( 'Always enabled and required.', 'mgm-manager-enhanced' ); ?></p>
                </div>

                <?php $phone_field = isset( $core_fields['phone'] ) ? $core_fields['phone'] : $this->get_clinic_apply_core_field_defaults()['phone']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][label]" value="<?php echo esc_attr( $phone_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][placeholder]" value="<?php echo esc_attr( $phone_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][helper]" value="<?php echo esc_attr( $phone_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][phone][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][phone][enabled]" value="1" <?php checked( ! empty( $phone_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][phone][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][phone][required]" value="1" <?php checked( ! empty( $phone_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $website_field = isset( $core_fields['website'] ) ? $core_fields['website'] : $this->get_clinic_apply_core_field_defaults()['website']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][label]" value="<?php echo esc_attr( $website_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][placeholder]" value="<?php echo esc_attr( $website_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][helper]" value="<?php echo esc_attr( $website_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][website][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][website][enabled]" value="1" <?php checked( ! empty( $website_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][website][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][website][required]" value="1" <?php checked( ! empty( $website_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $specialties_field = isset( $core_fields['specialties'] ) ? $core_fields['specialties'] : $this->get_clinic_apply_core_field_defaults()['specialties']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Specialties section', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][heading]" value="<?php echo esc_attr( $specialties_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][specialties][description]" rows="3"><?php echo esc_textarea( $specialties_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper note', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][helper]" value="<?php echo esc_attr( $specialties_field['helper'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'New specialty placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][new_placeholder]" value="<?php echo esc_attr( $specialties_field['new_placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][add_button]" value="<?php echo esc_attr( $specialties_field['add_button'] ); ?>" />
                    </label>
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][specialties][enabled]" value="1" />
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][specialties][required]" value="1" />
                    <p class="mgm-core-field-note"><?php esc_html_e( 'Always shown so clinics can identify their expertise.', 'mgm-manager-enhanced' ); ?></p>
                </div>

                <?php $locations_field = isset( $core_fields['locations'] ) ? $core_fields['locations'] : $this->get_clinic_apply_core_field_defaults()['locations']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Locations section', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][heading]" value="<?php echo esc_attr( $locations_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][locations][description]" rows="3"><?php echo esc_textarea( $locations_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Location placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][placeholder]" value="<?php echo esc_attr( $locations_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][helper]" value="<?php echo esc_attr( $locations_field['helper'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][add_button]" value="<?php echo esc_attr( $locations_field['add_button'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][locations][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][locations][enabled]" value="1" <?php checked( ! empty( $locations_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][locations][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][locations][required]" value="1" <?php checked( ! empty( $locations_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $short_field = isset( $core_fields['short'] ) ? $core_fields['short'] : $this->get_clinic_apply_core_field_defaults()['short']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Clinic details', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][heading]" value="<?php echo esc_attr( $short_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Field label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][label]" value="<?php echo esc_attr( $short_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][placeholder]" value="<?php echo esc_attr( $short_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][helper]" value="<?php echo esc_attr( $short_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][short][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][short][enabled]" value="1" <?php checked( ! empty( $short_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][short][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][short][required]" value="1" <?php checked( ! empty( $short_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $logo_field = isset( $core_fields['logo'] ) ? $core_fields['logo'] : $this->get_clinic_apply_core_field_defaults()['logo']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Logo upload', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][logo][label]" value="<?php echo esc_attr( $logo_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][logo][helper]" value="<?php echo esc_attr( $logo_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][logo][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][logo][enabled]" value="1" <?php checked( ! empty( $logo_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][logo][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][logo][required]" value="1" <?php checked( ! empty( $logo_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $doctors_field = isset( $core_fields['doctors'] ) ? $core_fields['doctors'] : $this->get_clinic_apply_core_field_defaults()['doctors']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Doctor mini-form', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][doctors][heading]" value="<?php echo esc_attr( $doctors_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][doctors][description]" rows="3"><?php echo esc_textarea( $doctors_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][doctors][add_button]" value="<?php echo esc_attr( $doctors_field['add_button'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][doctors][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][doctors][enabled]" value="1" <?php checked( ! empty( $doctors_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>
            </div>

            <script>
            (function(){
                var builder = document.getElementById('mgm-form-builder');
                var hidden = document.getElementById('mgm_form_fields_json');
                var addBtn = document.getElementById('mgm-add-form-field');
                if (!builder || !hidden || !addBtn) { return; }

                var initial = builder.getAttribute('data-fields') || hidden.value || '[]';
                function parse(json){
                    try {
                        var parsed = JSON.parse(json);
                        return Array.isArray(parsed) ? parsed : [];
                    } catch (err) {
                        return [];
                    }
                }

                var fields = parse(initial);

                var labels = {
                    label: '<?php echo esc_js( __( 'Field label', 'mgm-manager-enhanced' ) ); ?>',
                    key: '<?php echo esc_js( __( 'Field key', 'mgm-manager-enhanced' ) ); ?>',
                    type: '<?php echo esc_js( __( 'Field type', 'mgm-manager-enhanced' ) ); ?>',
                    width: '<?php echo esc_js( __( 'Field width', 'mgm-manager-enhanced' ) ); ?>',
                    required: '<?php echo esc_js( __( 'Required', 'mgm-manager-enhanced' ) ); ?>',
                    placeholder: '<?php echo esc_js( __( 'Placeholder', 'mgm-manager-enhanced' ) ); ?>',
                    helper: '<?php echo esc_js( __( 'Helper text', 'mgm-manager-enhanced' ) ); ?>',
                    options: '<?php echo esc_js( __( 'Options (one per line)', 'mgm-manager-enhanced' ) ); ?>',
                    remove: '<?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?>',
                    moveUp: '<?php echo esc_js( __( 'Move up', 'mgm-manager-enhanced' ) ); ?>',
                    moveDown: '<?php echo esc_js( __( 'Move down', 'mgm-manager-enhanced' ) ); ?>'
                };

                var typeOptions = [
                    { value: 'text', label: '<?php echo esc_js( __( 'Text input', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'email', label: '<?php echo esc_js( __( 'Email address', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'tel', label: '<?php echo esc_js( __( 'Phone number', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'url', label: '<?php echo esc_js( __( 'Website/URL', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'textarea', label: '<?php echo esc_js( __( 'Paragraph', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'select', label: '<?php echo esc_js( __( 'Dropdown', 'mgm-manager-enhanced' ) ); ?>' }
                ];

                var widthOptions = [
                    { value: 'full', label: '<?php echo esc_js( __( 'Full width', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'half', label: '<?php echo esc_js( __( 'Half width', 'mgm-manager-enhanced' ) ); ?>' }
                ];

                function esc(str){
                    return (str == null ? '' : String(str))
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#039;');
                }

                function sanitizeKey(value){
                    return (value || '')
                        .toString()
                        .toLowerCase()
                        .replace(/[^a-z0-9_]+/g, '-')
                        .replace(/-{2,}/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .substr(0, 64);
                }

                function ensureUniqueKey(base, skipIndex){
                    var candidate = base || 'field';
                    var suffix = 1;
                    function exists(key){
                        return fields.some(function(item, index){ return index !== skipIndex && item.key === key; });
                    }
                    var unique = candidate;
                    while (exists(unique)) {
                        unique = candidate + '-' + suffix++;
                    }
                    return unique;
                }

                function optionsAsText(field){
                    if (!Array.isArray(field.options)) {
                        return '';
                    }
                    return field.options.join('\n');
                }

                function sync(){
                    hidden.value = JSON.stringify(fields);
                }

                function createCard(field, index){
                    var typeChoices = typeOptions.map(function(opt){
                        var selected = field.type === opt.value ? ' selected' : '';
                        return '<option value="' + esc(opt.value) + '"' + selected + '>' + esc(opt.label) + '</option>';
                    }).join('');

                    var widthChoices = widthOptions.map(function(opt){
                        var selected = field.width === opt.value ? ' selected' : '';
                        return '<option value="' + esc(opt.value) + '"' + selected + '>' + esc(opt.label) + '</option>';
                    }).join('');

                    var showOptions = field.type === 'select';

                    var card = document.createElement('div');
                    card.className = 'mgm-form-builder-card';
                    card.setAttribute('data-index', index);
                    card.innerHTML = '' +
                        '<div class="mgm-form-builder-row">' +
                            '<label>' + esc(labels.label) + '<input type="text" data-field="label" value="' + esc(field.label || '') + '"></label>' +
                            '<label>' + esc(labels.key) + '<input type="text" data-field="key" value="' + esc(field.key || '') + '"></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row mgm-form-builder-row-split">' +
                            '<label>' + esc(labels.type) + '<select data-field="type">' + typeChoices + '</select></label>' +
                            '<label>' + esc(labels.width) + '<select data-field="width">' + widthChoices + '</select></label>' +
                            '<label class="mgm-form-builder-required"><input type="checkbox" data-field="required"' + (field.required ? ' checked' : '') + '> ' + esc(labels.required) + '</label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row">' +
                            '<label>' + esc(labels.placeholder) + '<input type="text" data-field="placeholder" value="' + esc(field.placeholder || '') + '"></label>' +
                            '<label>' + esc(labels.helper) + '<textarea data-field="helper" rows="2">' + esc(field.helper || '') + '</textarea></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row mgm-form-builder-row-options"' + (showOptions ? '' : ' style="display:none;"') + '>' +
                            '<label>' + esc(labels.options) + '<textarea data-field="options" rows="3">' + esc(optionsAsText(field)) + '</textarea></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-actions">' +
                            '<button type="button" class="button" data-action="move-up">' + esc(labels.moveUp) + '</button>' +
                            '<button type="button" class="button" data-action="move-down">' + esc(labels.moveDown) + '</button>' +
                            '<button type="button" class="button link-delete" data-action="remove">' + esc(labels.remove) + '</button>' +
                        '</div>';
                    return card;
                }

                function render(){
                    builder.innerHTML = '';
                    if (!fields.length) {
                        var empty = document.createElement('div');
                        empty.className = 'mgm-form-builder-empty';
                        empty.textContent = builder.getAttribute('data-empty') || '';
                        builder.appendChild(empty);
                        sync();
                        return;
                    }
                    fields.forEach(function(field, index){
                        field.label = field.label || '';
                        field.type = field.type || 'text';
                        field.width = field.width === 'half' ? 'half' : 'full';
                        field.required = !!field.required;
                        field.placeholder = field.placeholder || '';
                        field.helper = field.helper || '';
                        if (!Array.isArray(field.options)) {
                            field.options = [];
                        }
                        field.key = sanitizeKey(field.key || field.label || 'field-' + (index + 1));
                        field.key = ensureUniqueKey(field.key, index);
                        var card = createCard(field, index);
                        builder.appendChild(card);
                    });
                    sync();
                }

                addBtn.addEventListener('click', function(e){
                    e.preventDefault();
                    fields.push({
                        label: '',
                        key: '',
                        type: 'text',
                        placeholder: '',
                        helper: '',
                        required: false,
                        width: 'full',
                        options: []
                    });
                    render();
                });

                builder.addEventListener('input', function(e){
                    var target = e.target;
                    var card = target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;
                    var field = fields[index];
                    var fieldKey = target.getAttribute('data-field');
                    if (!fieldKey) return;

                    if (fieldKey === 'label') {
                        field.label = target.value;
                        if (!field.key) {
                            var auto = sanitizeKey(target.value);
                            if (auto) {
                                auto = ensureUniqueKey(auto, index);
                                field.key = auto;
                                var keyInput = card.querySelector('input[data-field="key"]');
                                if (keyInput) keyInput.value = auto;
                            }
                        }
                    } else if (fieldKey === 'key') {
                        var sanitized = sanitizeKey(target.value);
                        field.key = sanitized ? ensureUniqueKey(sanitized, index) : '';
                        target.value = field.key;
                    } else if (fieldKey === 'placeholder') {
                        field.placeholder = target.value;
                    } else if (fieldKey === 'helper') {
                        field.helper = target.value;
                    } else if (fieldKey === 'options') {
                        field.options = target.value.split(/\r?\n/).map(function(opt){ return opt.trim(); }).filter(function(opt){ return opt.length; });
                    }
                    sync();
                });

                builder.addEventListener('change', function(e){
                    var target = e.target;
                    var card = target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;
                    var field = fields[index];
                    var fieldKey = target.getAttribute('data-field');
                    if (!fieldKey) return;

                    if (fieldKey === 'type') {
                        field.type = target.value;
                        if (field.type !== 'select') {
                            field.options = [];
                        }
                        render();
                        return;
                    }

                    if (fieldKey === 'width') {
                        field.width = target.value === 'half' ? 'half' : 'full';
                    }

                    if (fieldKey === 'required') {
                        field.required = !!target.checked;
                    }

                    sync();
                });

                builder.addEventListener('click', function(e){
                    var action = e.target.getAttribute('data-action');
                    if (!action) return;
                    e.preventDefault();
                    var card = e.target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;

                    if (action === 'remove') {
                        fields.splice(index, 1);
                        render();
                        return;
                    }

                    if (action === 'move-up' && index > 0) {
                        var temp = fields[index - 1];
                        fields[index - 1] = fields[index];
                        fields[index] = temp;
                        render();
                        return;
                    }

                    if (action === 'move-down' && index < fields.length - 1) {
                        var next = fields[index + 1];
                        fields[index + 1] = fields[index];
                        fields[index] = next;
                        render();
                    }
                });

                var form = builder.closest('form');
                if (form) {
                    form.addEventListener('submit', function(){
                        sync();
                    });
                }

                render();
            })();
            </script>

            <?php submit_button( __( 'Save Changes', 'mgm-manager-enhanced' ) ); ?>
        </form>
        <?php
    }

    private function render_control_center_settings_tab() {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgm-control-card">
            <?php wp_nonce_field( 'mgm_control_save_settings' ); ?>
            <input type="hidden" name="action" value="mgm_control_save_settings" />
            <input type="hidden" name="return_tab" value="settings" />

            <h2><?php esc_html_e( 'Visual Settings', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_accent_color"><?php esc_html_e( 'Accent color', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="color" id="mgm_setting_accent_color" name="mgm_settings[accent_color]" value="<?php echo esc_attr( $this->get_setting( 'accent_color' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Used across public-facing buttons, highlights, and hero components.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <?php submit_button( __( 'Save Changes', 'mgm-manager-enhanced' ) ); ?>
        </form>

        <div class="mgm-control-card">
            <h2><?php esc_html_e( 'Quick Links', 'mgm-manager-enhanced' ); ?></h2>
            <p><?php esc_html_e( 'Review incoming applications directly from these shortcuts.', 'mgm-manager-enhanced' ); ?></p>
            <div class="mgm-control-actions">
                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $this->doctor_cpt . '&page=mgm_pending_doctors' ) ); ?>"><?php esc_html_e( 'Pending Doctors', 'mgm-manager-enhanced' ); ?></a>
                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $this->clinic_cpt . '&page=mgm_pending_clinics' ) ); ?>"><?php esc_html_e( 'Pending Clinics', 'mgm-manager-enhanced' ); ?></a>
            </div>
        </div>
        <?php
    }

    private function render_control_center_clinics_tab() {
        $status_filter   = isset( $_GET['clinic_status'] ) ? sanitize_key( wp_unslash( $_GET['clinic_status'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $status_filter, $allowed_filters, true ) ) {
            $status_filter = 'pending';
        }

        $terms = get_terms( [
            'taxonomy'   => $this->taxonomy,
            'hide_empty' => false,
            'orderby'    => 'name',
        ] );

        switch ( $status_filter ) {
            case 'all':
                $post_status = [ 'publish', 'pending', 'draft' ];
                break;
            case 'pending':
                $post_status = [ 'pending', 'draft' ];
                break;
            case 'draft':
                $post_status = 'draft';
                break;
            case 'publish':
            default:
                $post_status = 'publish';
                break;
        }

        $clinics = get_posts( [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => $post_status,
            'posts_per_page' => 50,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ] );

        ?>
        <div class="mgm-control-card">
            <h2><?php esc_html_e( 'Add New Clinic', 'mgm-manager-enhanced' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'mgm_control_add_clinic' ); ?>
                <input type="hidden" name="action" value="mgm_control_add_clinic" />
                <input type="hidden" name="return_tab" value="clinics" />
                <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />

                <div class="mgm-control-columns">
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_new_clinic_title"><strong><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_new_clinic_title" name="clinic_title" required />
                        </p>
                        <p>
                            <label for="mgm_new_clinic_status"><strong><?php esc_html_e( 'Status', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <select id="mgm_new_clinic_status" name="clinic_status">
                                <option value="pending" selected><?php esc_html_e( 'Pending review', 'mgm-manager-enhanced' ); ?></option>
                                <option value="draft"><?php esc_html_e( 'Draft', 'mgm-manager-enhanced' ); ?></option>
                                <option value="publish"><?php esc_html_e( 'Published', 'mgm-manager-enhanced' ); ?></option>
                            </select>
                        </p>
                        <p>
                            <label for="mgm_new_clinic_phone"><strong><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_new_clinic_phone" name="clinic_phone" />
                        </p>
                        <p>
                            <label for="mgm_new_clinic_website"><strong><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="url" class="regular-text" id="mgm_new_clinic_website" name="clinic_website" />
                        </p>
                    </div>
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_new_clinic_locations"><strong><?php esc_html_e( 'Locations', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_new_clinic_locations" name="clinic_locations"></textarea>
                            <span class="description"><?php esc_html_e( 'One location per line.', 'mgm-manager-enhanced' ); ?></span>
                        </p>
                        <p>
                            <strong><?php esc_html_e( 'Specialties', 'mgm-manager-enhanced' ); ?></strong><br />
                            <div class="mgm-specialty-checklist">
                                <?php
                                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                                    foreach ( $terms as $term ) {
                                        echo '<label><input type="checkbox" name="clinic_specialties[]" value="' . esc_attr( $term->term_id ) . '"> ' . esc_html( $term->name ) . '</label>';
                                    }
                                } else {
                                    echo '<span>' . esc_html__( 'No specialties defined yet.', 'mgm-manager-enhanced' ) . '</span>';
                                }
                                ?>
                            </div>
                            <p class="description"><?php printf( esc_html__( 'Select up to %d specialties.', 'mgm-manager-enhanced' ), self::MAX_SPECIALTIES_PER_CLINIC ); ?></p>
                        </p>
                        <p>
                            <label for="mgm_new_clinic_short"><strong><?php esc_html_e( 'Short description', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_new_clinic_short" name="clinic_short_description"></textarea>
                        </p>
                    </div>
                </div>

                <div class="mgm-control-actions">
                    <?php submit_button( __( 'Add Clinic', 'mgm-manager-enhanced' ), 'primary', 'submit', false ); ?>
                </div>
            </form>
        </div>

        <h2><?php esc_html_e( 'Existing Clinics', 'mgm-manager-enhanced' ); ?></h2>
        <?php
        $status_links = [
            'pending' => __( 'Pending', 'mgm-manager-enhanced' ),
            'publish' => __( 'Published', 'mgm-manager-enhanced' ),
            'draft'   => __( 'Drafts', 'mgm-manager-enhanced' ),
            'all'     => __( 'All', 'mgm-manager-enhanced' ),
        ];
        echo '<ul class="subsubsub">';
        $count = 0;
        foreach ( $status_links as $key => $label ) {
            $url   = add_query_arg( [ 'page' => 'mgm_manager_control', 'tab' => 'clinics', 'clinic_status' => $key ], admin_url( 'admin.php' ) );
            $class = $status_filter === $key ? ' class="current"' : '';
            echo '<li><a href="' . esc_url( $url ) . '"' . $class . '>' . esc_html( $label ) . '</a>';
            if ( ++$count < count( $status_links ) ) {
                echo ' | ';
            }
            echo '</li>';
        }
        echo '</ul>';

        if ( empty( $clinics ) ) {
            echo '<p>' . esc_html__( 'No clinics found for this filter.', 'mgm-manager-enhanced' ) . '</p>';
            return;
        }

        foreach ( $clinics as $clinic ) {
            $locations = get_post_meta( $clinic->ID, '_mgm_locations', true );
            if ( ! is_array( $locations ) ) {
                $locations = [];
            }
            $location_text = implode( "\n", $locations );
            $short_desc    = get_post_meta( $clinic->ID, '_mgm_short_description', true );
            $phone         = get_post_meta( $clinic->ID, '_mgm_phone', true );
            $website       = get_post_meta( $clinic->ID, '_mgm_website', true );
            $selected_terms = wp_get_post_terms( $clinic->ID, $this->taxonomy, [ 'fields' => 'ids' ] );
            if ( is_wp_error( $selected_terms ) ) {
                $selected_terms = [];
            }

            echo '<div class="mgm-control-card">';
            echo '<h2>' . esc_html( get_the_title( $clinic->ID ) ) . ' <span style="font-size:12px;font-weight:normal;color:#555;">(' . esc_html( ucfirst( $clinic->post_status ) ) . ')</span></h2>';

            ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'mgm_control_update_clinic_' . $clinic->ID ); ?>
                <input type="hidden" name="action" value="mgm_control_update_clinic" />
                <input type="hidden" name="return_tab" value="clinics" />
                <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />

                <div class="mgm-control-columns">
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_clinic_title_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_clinic_title_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_title" value="<?php echo esc_attr( get_the_title( $clinic->ID ) ); ?>" required />
                        </p>
                        <p>
                            <label for="mgm_clinic_status_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Status', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <select id="mgm_clinic_status_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_status">
                                <option value="pending" <?php selected( $clinic->post_status, 'pending' ); ?>><?php esc_html_e( 'Pending review', 'mgm-manager-enhanced' ); ?></option>
                                <option value="draft" <?php selected( $clinic->post_status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'mgm-manager-enhanced' ); ?></option>
                                <option value="publish" <?php selected( $clinic->post_status, 'publish' ); ?>><?php esc_html_e( 'Published', 'mgm-manager-enhanced' ); ?></option>
                            </select>
                        </p>
                        <p>
                            <label for="mgm_clinic_phone_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_clinic_phone_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_phone" value="<?php echo esc_attr( $phone ); ?>" />
                        </p>
                        <p>
                            <label for="mgm_clinic_website_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="url" class="regular-text" id="mgm_clinic_website_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_website" value="<?php echo esc_attr( $website ); ?>" />
                        </p>
                    </div>
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_clinic_locations_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Locations', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_clinic_locations_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_locations"><?php echo esc_textarea( $location_text ); ?></textarea>
                            <span class="description"><?php esc_html_e( 'One location per line.', 'mgm-manager-enhanced' ); ?></span>
                        </p>
                        <p>
                            <strong><?php esc_html_e( 'Specialties', 'mgm-manager-enhanced' ); ?></strong><br />
                            <div class="mgm-specialty-checklist">
                                <?php
                                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                                    foreach ( $terms as $term ) {
                                        echo '<label><input type="checkbox" name="clinic_specialties[]" value="' . esc_attr( $term->term_id ) . '" ' . checked( in_array( $term->term_id, $selected_terms, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
                                    }
                                } else {
                                    echo '<span>' . esc_html__( 'No specialties defined yet.', 'mgm-manager-enhanced' ) . '</span>';
                                }
                                ?>
                            </div>
                            <p class="description"><?php printf( esc_html__( 'Select up to %d specialties.', 'mgm-manager-enhanced' ), self::MAX_SPECIALTIES_PER_CLINIC ); ?></p>
                        </p>
                        <p>
                            <label for="mgm_clinic_short_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Short description', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_clinic_short_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_short_description"><?php echo esc_textarea( $short_desc ); ?></textarea>
                        </p>
                    </div>
                </div>

                <div class="mgm-control-actions">
                    <?php submit_button( __( 'Save Clinic', 'mgm-manager-enhanced' ), 'primary', 'submit', false ); ?>
                </div>
            </form>

            <div class="mgm-control-actions">
                <?php if ( 'publish' !== $clinic->post_status ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'mgm_control_approve_clinic_' . $clinic->ID ); ?>
                        <input type="hidden" name="action" value="mgm_control_approve_clinic" />
                        <input type="hidden" name="return_tab" value="clinics" />
                        <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                        <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />
                        <?php submit_button( __( 'Approve Clinic', 'mgm-manager-enhanced' ), 'secondary', 'submit', false ); ?>
                    </form>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Move this clinic to the trash?', 'mgm-manager-enhanced' ) ); ?>');">
                    <?php wp_nonce_field( 'mgm_control_delete_clinic_' . $clinic->ID ); ?>
                    <input type="hidden" name="action" value="mgm_control_delete_clinic" />
                    <input type="hidden" name="return_tab" value="clinics" />
                    <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                    <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />
                    <?php submit_button( __( 'Move to Trash', 'mgm-manager-enhanced' ), 'delete', 'submit', false ); ?>
                </form>
            </div>
            <?php
            echo '</div>';
        }
    }

    public function handle_control_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        check_admin_referer( 'mgm_control_save_settings' );

        $input = isset( $_POST['mgm_settings'] ) ? (array) wp_unslash( $_POST['mgm_settings'] ) : [];
        $sanitized = $this->sanitize_settings_input( $input );
        update_option( $this->settings_option_key, $sanitized );

        $this->settings = wp_parse_args( $sanitized, $this->get_default_settings() );
        $accent = isset( $this->settings['accent_color'] ) ? sanitize_hex_color( $this->settings['accent_color'] ) : '';
        if ( $accent ) {
            $this->accent                    = $accent;
            $this->settings['accent_color'] = $accent;
        } else {
            $default_accent                  = $this->get_default_settings()['accent_color'];
            $this->accent                    = $default_accent;
            $this->settings['accent_color'] = $default_accent;
        }

        $tab = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'shortcodes';

        $this->redirect_control_center( [
            'tab'     => $tab,
            'updated' => '1',
        ] );
    }

    public function handle_control_add_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        check_admin_referer( 'mgm_control_add_clinic' );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $title = isset( $_POST['clinic_title'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_title'] ) ) : '';
        if ( '' === $title ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'missing_title',
            ] );
        }

        $status         = isset( $_POST['clinic_status'] ) ? sanitize_key( wp_unslash( $_POST['clinic_status'] ) ) : 'pending';
        $allowed_status = [ 'pending', 'draft', 'publish' ];
        if ( ! in_array( $status, $allowed_status, true ) ) {
            $status = 'pending';
        }

        $phone      = isset( $_POST['clinic_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_phone'] ) ) : '';
        $website    = isset( $_POST['clinic_website'] ) ? esc_url_raw( wp_unslash( $_POST['clinic_website'] ) ) : '';
        $short_desc = isset( $_POST['clinic_short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_short_description'] ) ) : '';
        $locations_raw = isset( $_POST['clinic_locations'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_locations'] ) ) : '';
        $locations = array_filter( array_map( 'trim', preg_split( '/\r?\n/', $locations_raw ) ) );

        $term_ids = [];
        if ( isset( $_POST['clinic_specialties'] ) ) {
            $raw_terms = (array) wp_unslash( $_POST['clinic_specialties'] );
            $term_ids  = array_filter( array_map( 'intval', $raw_terms ) );
            $term_ids  = $this->enforce_clinic_specialty_limit( $term_ids );
        }

        $post_id = wp_insert_post( [
            'post_type'   => $this->clinic_cpt,
            'post_status' => $status,
            'post_title'  => $title,
        ] );

        if ( ! $post_id || is_wp_error( $post_id ) ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'save_failed',
            ] );
        }

        update_post_meta( $post_id, '_mgm_phone', $phone );
        update_post_meta( $post_id, '_mgm_website', $website );
        update_post_meta( $post_id, '_mgm_short_description', $short_desc );
        update_post_meta( $post_id, '_mgm_locations', $locations );
        wp_set_post_terms( $post_id, $term_ids, $this->taxonomy );

        $this->redirect_control_center( [
            'tab'           => 'clinics',
            'clinic_status' => $filter,
            'added'         => '1',
        ] );
    }

    public function handle_control_update_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_update_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $title = isset( $_POST['clinic_title'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_title'] ) ) : '';
        if ( '' === $title ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'missing_title',
            ] );
        }

        $status         = isset( $_POST['clinic_status'] ) ? sanitize_key( wp_unslash( $_POST['clinic_status'] ) ) : 'pending';
        $allowed_status = [ 'pending', 'draft', 'publish' ];
        if ( ! in_array( $status, $allowed_status, true ) ) {
            $status = 'pending';
        }

        $phone      = isset( $_POST['clinic_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_phone'] ) ) : '';
        $website    = isset( $_POST['clinic_website'] ) ? esc_url_raw( wp_unslash( $_POST['clinic_website'] ) ) : '';
        $short_desc = isset( $_POST['clinic_short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_short_description'] ) ) : '';
        $locations_raw = isset( $_POST['clinic_locations'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_locations'] ) ) : '';
        $locations = array_filter( array_map( 'trim', preg_split( '/\r?\n/', $locations_raw ) ) );

        $term_ids = [];
        if ( isset( $_POST['clinic_specialties'] ) ) {
            $raw_terms = (array) wp_unslash( $_POST['clinic_specialties'] );
            $term_ids  = array_filter( array_map( 'intval', $raw_terms ) );
            $term_ids  = $this->enforce_clinic_specialty_limit( $term_ids );
        }

        $updated = wp_update_post( [
            'ID'          => $clinic_id,
            'post_title'  => $title,
            'post_status' => $status,
        ], true );

        if ( is_wp_error( $updated ) ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'save_failed',
            ] );
        }

        update_post_meta( $clinic_id, '_mgm_phone', $phone );
        update_post_meta( $clinic_id, '_mgm_website', $website );
        update_post_meta( $clinic_id, '_mgm_short_description', $short_desc );
        update_post_meta( $clinic_id, '_mgm_locations', $locations );
        wp_set_post_terms( $clinic_id, $term_ids, $this->taxonomy );

        $this->redirect_control_center( [
            'tab'            => 'clinics',
            'clinic_status'  => $filter,
            'clinic_updated' => '1',
        ] );
    }

    public function handle_control_delete_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_delete_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        wp_trash_post( $clinic_id );

        $this->redirect_control_center( [
            'tab'            => 'clinics',
            'clinic_status'  => $filter,
            'clinic_deleted' => '1',
        ] );
    }

    public function handle_control_approve_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_approve_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $this->publish_clinic_with_associated( $clinic_id );

        $this->redirect_control_center( [
            'tab'             => 'clinics',
            'clinic_status'   => $filter,
            'clinic_approved' => '1',
        ] );
    }


    public function clinic_meta_box_cb( $post ) {
        wp_nonce_field( self::NONCE_SAVE_CLINIC_META, 'mgm_clinic_meta_nonce' );
        $locations   = get_post_meta( $post->ID, '_mgm_locations', true );
        if ( ! is_array( $locations ) ) $locations = [];
        $phone       = get_post_meta( $post->ID, '_mgm_phone', true );
        $website     = get_post_meta( $post->ID, '_mgm_website', true );
        $description = get_post_meta( $post->ID, '_mgm_short_description', true );
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgm-control-card">
            <?php wp_nonce_field( 'mgm_control_save_settings' ); ?>
            <input type="hidden" name="action" value="mgm_control_save_settings" />
            <input type="hidden" name="return_tab" value="shortcodes" />

            <h2><?php esc_html_e( 'Clinic Application Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_heading" name="mgm_settings[clinic_apply_heading]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_clinic_apply_intro" name="mgm_settings[clinic_apply_intro]"><?php echo esc_textarea( $this->get_setting( 'clinic_apply_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Optional message displayed above the clinic application form. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_success"><?php esc_html_e( 'Success message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><textarea class="large-text" rows="3" id="mgm_setting_clinic_apply_success" name="mgm_settings[clinic_apply_success]"><?php echo esc_textarea( $this->get_setting( 'clinic_apply_success' ) ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_toast"><?php esc_html_e( 'Toast confirmation text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_toast" name="mgm_settings[clinic_apply_toast]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_toast' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_apply_submit_label"><?php esc_html_e( 'Submit button label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_apply_submit_label" name="mgm_settings[clinic_apply_submit_label]" value="<?php echo esc_attr( $this->get_setting( 'clinic_apply_submit_label' ) ); ?>" /></td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Clinic Directory Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_heading" name="mgm_settings[clinic_directory_heading]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_clinic_directory_intro" name="mgm_settings[clinic_directory_intro]"><?php echo esc_textarea( $this->get_setting( 'clinic_directory_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_search_placeholder" name="mgm_settings[clinic_directory_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_all_specialties"><?php esc_html_e( 'All specialties label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_clinic_directory_all_specialties" name="mgm_settings[clinic_directory_all_specialties]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_all_specialties' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_clinic_directory_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_clinic_directory_no_results" name="mgm_settings[clinic_directory_no_results]" value="<?php echo esc_attr( $this->get_setting( 'clinic_directory_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Shown when no clinics match the directory filters.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Doctor Directory Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_heading" name="mgm_settings[doctor_directory_heading]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_doctor_directory_intro" name="mgm_settings[doctor_directory_intro]"><?php echo esc_textarea( $this->get_setting( 'doctor_directory_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_search_placeholder" name="mgm_settings[doctor_directory_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_specialty_placeholder"><?php esc_html_e( 'Specialty filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_specialty_placeholder" name="mgm_settings[doctor_directory_specialty_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_specialty_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_clinic_placeholder"><?php esc_html_e( 'Clinic filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_directory_clinic_placeholder" name="mgm_settings[doctor_directory_clinic_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_clinic_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_directory_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_doctor_directory_no_results" name="mgm_settings[doctor_directory_no_results]" value="<?php echo esc_attr( $this->get_setting( 'doctor_directory_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Shown when no doctors match the directory filters.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Doctor List Shortcode', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_heading"><?php esc_html_e( 'Heading', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_heading" name="mgm_settings[doctor_list_heading]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_heading' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_intro"><?php esc_html_e( 'Intro text', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <textarea class="large-text" rows="3" id="mgm_setting_doctor_list_intro" name="mgm_settings[doctor_list_intro]"><?php echo esc_textarea( $this->get_setting( 'doctor_list_intro' ) ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Displayed underneath the heading. Basic HTML is allowed.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_search_placeholder"><?php esc_html_e( 'Search placeholder', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_search_placeholder" name="mgm_settings[doctor_list_search_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_search_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_specialty_placeholder"><?php esc_html_e( 'Specialty filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_specialty_placeholder" name="mgm_settings[doctor_list_specialty_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_specialty_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_clinic_placeholder"><?php esc_html_e( 'Clinic filter label', 'mgm-manager-enhanced' ); ?></label></th>
                        <td><input type="text" class="regular-text" id="mgm_setting_doctor_list_clinic_placeholder" name="mgm_settings[doctor_list_clinic_placeholder]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_clinic_placeholder' ) ); ?>" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="mgm_setting_doctor_list_no_results"><?php esc_html_e( 'No results message', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="text" class="regular-text" id="mgm_setting_doctor_list_no_results" name="mgm_settings[doctor_list_no_results]" value="<?php echo esc_attr( $this->get_setting( 'doctor_list_no_results' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Displayed when the doctor list shortcode has no matching entries.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <h2><?php esc_html_e( 'Clinic Application Form Builder', 'mgm-manager-enhanced' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Add optional fields to the public clinic application form. Drag controls are not required — use the move buttons to reorder fields. Required fields must be completed before an application is submitted.', 'mgm-manager-enhanced' ); ?></p>
            <?php
            $form_fields = $this->get_setting( 'clinic_apply_form_fields' );
            if ( ! is_array( $form_fields ) ) {
                $form_fields = [];
            }
            $encoded_fields = wp_json_encode( $form_fields );
            ?>
            <input type="hidden" id="mgm_form_fields_json" name="mgm_settings[clinic_apply_form_fields]" value="<?php echo esc_attr( $encoded_fields ); ?>" />
            <div class="mgm-form-builder" id="mgm-form-builder" data-fields="<?php echo esc_attr( $encoded_fields ); ?>" data-empty="<?php echo esc_attr__( 'No custom fields yet — add your first field to collect extra clinic details.', 'mgm-manager-enhanced' ); ?>">
            </div>
            <p class="mgm-form-builder-add">
                <button type="button" class="button button-secondary" id="mgm-add-form-field">＋ <?php esc_html_e( 'Add field', 'mgm-manager-enhanced' ); ?></button>
            </p>
            <p class="description"><?php esc_html_e( 'Field keys are saved to the clinic draft as metadata so reviewers can see every response.', 'mgm-manager-enhanced' ); ?></p>

            <?php $core_fields = $this->get_clinic_apply_core_fields(); ?>
            <h3><?php esc_html_e( 'Core application fields', 'mgm-manager-enhanced' ); ?></h3>
            <p class="description"><?php esc_html_e( 'Adjust the built-in fields shown on the Join MGM clinic application. Update labels, helper text, button copy, and whether each section is required or visible.', 'mgm-manager-enhanced' ); ?></p>
            <div class="mgm-core-fields-grid">
                <?php $name_field = isset( $core_fields['name'] ) ? $core_fields['name'] : $this->get_clinic_apply_core_field_defaults()['name']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][label]" value="<?php echo esc_attr( $name_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][placeholder]" value="<?php echo esc_attr( $name_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][name][helper]" value="<?php echo esc_attr( $name_field['helper'] ); ?>" />
                    </label>
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][name][enabled]" value="1" />
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][name][required]" value="1" />
                    <p class="mgm-core-field-note"><?php esc_html_e( 'Always enabled and required.', 'mgm-manager-enhanced' ); ?></p>
                </div>

                <?php $phone_field = isset( $core_fields['phone'] ) ? $core_fields['phone'] : $this->get_clinic_apply_core_field_defaults()['phone']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][label]" value="<?php echo esc_attr( $phone_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][placeholder]" value="<?php echo esc_attr( $phone_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][phone][helper]" value="<?php echo esc_attr( $phone_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][phone][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][phone][enabled]" value="1" <?php checked( ! empty( $phone_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][phone][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][phone][required]" value="1" <?php checked( ! empty( $phone_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $website_field = isset( $core_fields['website'] ) ? $core_fields['website'] : $this->get_clinic_apply_core_field_defaults()['website']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][label]" value="<?php echo esc_attr( $website_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][placeholder]" value="<?php echo esc_attr( $website_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][website][helper]" value="<?php echo esc_attr( $website_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][website][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][website][enabled]" value="1" <?php checked( ! empty( $website_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][website][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][website][required]" value="1" <?php checked( ! empty( $website_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $specialties_field = isset( $core_fields['specialties'] ) ? $core_fields['specialties'] : $this->get_clinic_apply_core_field_defaults()['specialties']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Specialties section', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][heading]" value="<?php echo esc_attr( $specialties_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][specialties][description]" rows="3"><?php echo esc_textarea( $specialties_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper note', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][helper]" value="<?php echo esc_attr( $specialties_field['helper'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'New specialty placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][new_placeholder]" value="<?php echo esc_attr( $specialties_field['new_placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][specialties][add_button]" value="<?php echo esc_attr( $specialties_field['add_button'] ); ?>" />
                    </label>
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][specialties][enabled]" value="1" />
                    <input type="hidden" name="mgm_settings[clinic_apply_core_fields][specialties][required]" value="1" />
                    <p class="mgm-core-field-note"><?php esc_html_e( 'Always shown so clinics can identify their expertise.', 'mgm-manager-enhanced' ); ?></p>
                </div>

                <?php $locations_field = isset( $core_fields['locations'] ) ? $core_fields['locations'] : $this->get_clinic_apply_core_field_defaults()['locations']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Locations section', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][heading]" value="<?php echo esc_attr( $locations_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][locations][description]" rows="3"><?php echo esc_textarea( $locations_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Location placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][placeholder]" value="<?php echo esc_attr( $locations_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][helper]" value="<?php echo esc_attr( $locations_field['helper'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][locations][add_button]" value="<?php echo esc_attr( $locations_field['add_button'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][locations][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][locations][enabled]" value="1" <?php checked( ! empty( $locations_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][locations][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][locations][required]" value="1" <?php checked( ! empty( $locations_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $short_field = isset( $core_fields['short'] ) ? $core_fields['short'] : $this->get_clinic_apply_core_field_defaults()['short']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Clinic details', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][heading]" value="<?php echo esc_attr( $short_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Field label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][label]" value="<?php echo esc_attr( $short_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Placeholder', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][placeholder]" value="<?php echo esc_attr( $short_field['placeholder'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][short][helper]" value="<?php echo esc_attr( $short_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][short][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][short][enabled]" value="1" <?php checked( ! empty( $short_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][short][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][short][required]" value="1" <?php checked( ! empty( $short_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $logo_field = isset( $core_fields['logo'] ) ? $core_fields['logo'] : $this->get_clinic_apply_core_field_defaults()['logo']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Logo upload', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][logo][label]" value="<?php echo esc_attr( $logo_field['label'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Helper text', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][logo][helper]" value="<?php echo esc_attr( $logo_field['helper'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][logo][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][logo][enabled]" value="1" <?php checked( ! empty( $logo_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][logo][required]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][logo][required]" value="1" <?php checked( ! empty( $logo_field['required'] ) ); ?> /> <?php esc_html_e( 'Required', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>

                <?php $doctors_field = isset( $core_fields['doctors'] ) ? $core_fields['doctors'] : $this->get_clinic_apply_core_field_defaults()['doctors']; ?>
                <div class="mgm-core-field-card">
                    <h3><?php esc_html_e( 'Doctor mini-form', 'mgm-manager-enhanced' ); ?></h3>
                    <label>
                        <span><?php esc_html_e( 'Section heading', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][doctors][heading]" value="<?php echo esc_attr( $doctors_field['heading'] ); ?>" />
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Description', 'mgm-manager-enhanced' ); ?></span>
                        <textarea name="mgm_settings[clinic_apply_core_fields][doctors][description]" rows="3"><?php echo esc_textarea( $doctors_field['description'] ); ?></textarea>
                    </label>
                    <label>
                        <span><?php esc_html_e( 'Add button label', 'mgm-manager-enhanced' ); ?></span>
                        <input type="text" name="mgm_settings[clinic_apply_core_fields][doctors][add_button]" value="<?php echo esc_attr( $doctors_field['add_button'] ); ?>" />
                    </label>
                    <div class="mgm-core-field-flags">
                        <input type="hidden" name="mgm_settings[clinic_apply_core_fields][doctors][enabled]" value="0" />
                        <label><input type="checkbox" name="mgm_settings[clinic_apply_core_fields][doctors][enabled]" value="1" <?php checked( ! empty( $doctors_field['enabled'] ) ); ?> /> <?php esc_html_e( 'Enabled', 'mgm-manager-enhanced' ); ?></label>
                    </div>
                </div>
            </div>

            <script>
            (function(){
                var builder = document.getElementById('mgm-form-builder');
                var hidden = document.getElementById('mgm_form_fields_json');
                var addBtn = document.getElementById('mgm-add-form-field');
                if (!builder || !hidden || !addBtn) { return; }

                var initial = builder.getAttribute('data-fields') || hidden.value || '[]';
                function parse(json){
                    try {
                        var parsed = JSON.parse(json);
                        return Array.isArray(parsed) ? parsed : [];
                    } catch (err) {
                        return [];
                    }
                }

                var fields = parse(initial);

                var labels = {
                    label: '<?php echo esc_js( __( 'Field label', 'mgm-manager-enhanced' ) ); ?>',
                    key: '<?php echo esc_js( __( 'Field key', 'mgm-manager-enhanced' ) ); ?>',
                    type: '<?php echo esc_js( __( 'Field type', 'mgm-manager-enhanced' ) ); ?>',
                    width: '<?php echo esc_js( __( 'Field width', 'mgm-manager-enhanced' ) ); ?>',
                    required: '<?php echo esc_js( __( 'Required', 'mgm-manager-enhanced' ) ); ?>',
                    placeholder: '<?php echo esc_js( __( 'Placeholder', 'mgm-manager-enhanced' ) ); ?>',
                    helper: '<?php echo esc_js( __( 'Helper text', 'mgm-manager-enhanced' ) ); ?>',
                    options: '<?php echo esc_js( __( 'Options (one per line)', 'mgm-manager-enhanced' ) ); ?>',
                    remove: '<?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?>',
                    moveUp: '<?php echo esc_js( __( 'Move up', 'mgm-manager-enhanced' ) ); ?>',
                    moveDown: '<?php echo esc_js( __( 'Move down', 'mgm-manager-enhanced' ) ); ?>'
                };

                var typeOptions = [
                    { value: 'text', label: '<?php echo esc_js( __( 'Text input', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'email', label: '<?php echo esc_js( __( 'Email address', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'tel', label: '<?php echo esc_js( __( 'Phone number', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'url', label: '<?php echo esc_js( __( 'Website/URL', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'textarea', label: '<?php echo esc_js( __( 'Paragraph', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'select', label: '<?php echo esc_js( __( 'Dropdown', 'mgm-manager-enhanced' ) ); ?>' }
                ];

                var widthOptions = [
                    { value: 'full', label: '<?php echo esc_js( __( 'Full width', 'mgm-manager-enhanced' ) ); ?>' },
                    { value: 'half', label: '<?php echo esc_js( __( 'Half width', 'mgm-manager-enhanced' ) ); ?>' }
                ];

                function esc(str){
                    return (str == null ? '' : String(str))
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#039;');
                }

                function sanitizeKey(value){
                    return (value || '')
                        .toString()
                        .toLowerCase()
                        .replace(/[^a-z0-9_]+/g, '-')
                        .replace(/-{2,}/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .substr(0, 64);
                }

                function ensureUniqueKey(base, skipIndex){
                    var candidate = base || 'field';
                    var suffix = 1;
                    function exists(key){
                        return fields.some(function(item, index){ return index !== skipIndex && item.key === key; });
                    }
                    var unique = candidate;
                    while (exists(unique)) {
                        unique = candidate + '-' + suffix++;
                    }
                    return unique;
                }

                function optionsAsText(field){
                    if (!Array.isArray(field.options)) {
                        return '';
                    }
                    return field.options.join('\n');
                }

                function sync(){
                    hidden.value = JSON.stringify(fields);
                }

                function createCard(field, index){
                    var typeChoices = typeOptions.map(function(opt){
                        var selected = field.type === opt.value ? ' selected' : '';
                        return '<option value="' + esc(opt.value) + '"' + selected + '>' + esc(opt.label) + '</option>';
                    }).join('');

                    var widthChoices = widthOptions.map(function(opt){
                        var selected = field.width === opt.value ? ' selected' : '';
                        return '<option value="' + esc(opt.value) + '"' + selected + '>' + esc(opt.label) + '</option>';
                    }).join('');

                    var showOptions = field.type === 'select';

                    var card = document.createElement('div');
                    card.className = 'mgm-form-builder-card';
                    card.setAttribute('data-index', index);
                    card.innerHTML = '' +
                        '<div class="mgm-form-builder-row">' +
                            '<label>' + esc(labels.label) + '<input type="text" data-field="label" value="' + esc(field.label || '') + '"></label>' +
                            '<label>' + esc(labels.key) + '<input type="text" data-field="key" value="' + esc(field.key || '') + '"></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row mgm-form-builder-row-split">' +
                            '<label>' + esc(labels.type) + '<select data-field="type">' + typeChoices + '</select></label>' +
                            '<label>' + esc(labels.width) + '<select data-field="width">' + widthChoices + '</select></label>' +
                            '<label class="mgm-form-builder-required"><input type="checkbox" data-field="required"' + (field.required ? ' checked' : '') + '> ' + esc(labels.required) + '</label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row">' +
                            '<label>' + esc(labels.placeholder) + '<input type="text" data-field="placeholder" value="' + esc(field.placeholder || '') + '"></label>' +
                            '<label>' + esc(labels.helper) + '<textarea data-field="helper" rows="2">' + esc(field.helper || '') + '</textarea></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-row mgm-form-builder-row-options"' + (showOptions ? '' : ' style="display:none;"') + '>' +
                            '<label>' + esc(labels.options) + '<textarea data-field="options" rows="3">' + esc(optionsAsText(field)) + '</textarea></label>' +
                        '</div>' +
                        '<div class="mgm-form-builder-actions">' +
                            '<button type="button" class="button" data-action="move-up">' + esc(labels.moveUp) + '</button>' +
                            '<button type="button" class="button" data-action="move-down">' + esc(labels.moveDown) + '</button>' +
                            '<button type="button" class="button link-delete" data-action="remove">' + esc(labels.remove) + '</button>' +
                        '</div>';
                    return card;
                }

                function render(){
                    builder.innerHTML = '';
                    if (!fields.length) {
                        var empty = document.createElement('div');
                        empty.className = 'mgm-form-builder-empty';
                        empty.textContent = builder.getAttribute('data-empty') || '';
                        builder.appendChild(empty);
                        sync();
                        return;
                    }
                    fields.forEach(function(field, index){
                        field.label = field.label || '';
                        field.type = field.type || 'text';
                        field.width = field.width === 'half' ? 'half' : 'full';
                        field.required = !!field.required;
                        field.placeholder = field.placeholder || '';
                        field.helper = field.helper || '';
                        if (!Array.isArray(field.options)) {
                            field.options = [];
                        }
                        field.key = sanitizeKey(field.key || field.label || 'field-' + (index + 1));
                        field.key = ensureUniqueKey(field.key, index);
                        var card = createCard(field, index);
                        builder.appendChild(card);
                    });
                    sync();
                }

                addBtn.addEventListener('click', function(e){
                    e.preventDefault();
                    fields.push({
                        label: '',
                        key: '',
                        type: 'text',
                        placeholder: '',
                        helper: '',
                        required: false,
                        width: 'full',
                        options: []
                    });
                    render();
                });

                builder.addEventListener('input', function(e){
                    var target = e.target;
                    var card = target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;
                    var field = fields[index];
                    var fieldKey = target.getAttribute('data-field');
                    if (!fieldKey) return;

                    if (fieldKey === 'label') {
                        field.label = target.value;
                        if (!field.key) {
                            var auto = sanitizeKey(target.value);
                            if (auto) {
                                auto = ensureUniqueKey(auto, index);
                                field.key = auto;
                                var keyInput = card.querySelector('input[data-field="key"]');
                                if (keyInput) keyInput.value = auto;
                            }
                        }
                    } else if (fieldKey === 'key') {
                        var sanitized = sanitizeKey(target.value);
                        field.key = sanitized ? ensureUniqueKey(sanitized, index) : '';
                        target.value = field.key;
                    } else if (fieldKey === 'placeholder') {
                        field.placeholder = target.value;
                    } else if (fieldKey === 'helper') {
                        field.helper = target.value;
                    } else if (fieldKey === 'options') {
                        field.options = target.value.split(/\r?\n/).map(function(opt){ return opt.trim(); }).filter(function(opt){ return opt.length; });
                    }
                    sync();
                });

                builder.addEventListener('change', function(e){
                    var target = e.target;
                    var card = target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;
                    var field = fields[index];
                    var fieldKey = target.getAttribute('data-field');
                    if (!fieldKey) return;

                    if (fieldKey === 'type') {
                        field.type = target.value;
                        if (field.type !== 'select') {
                            field.options = [];
                        }
                        render();
                        return;
                    }

                    if (fieldKey === 'width') {
                        field.width = target.value === 'half' ? 'half' : 'full';
                    }

                    if (fieldKey === 'required') {
                        field.required = !!target.checked;
                    }

                    sync();
                });

                builder.addEventListener('click', function(e){
                    var action = e.target.getAttribute('data-action');
                    if (!action) return;
                    e.preventDefault();
                    var card = e.target.closest('.mgm-form-builder-card');
                    if (!card) return;
                    var index = parseInt(card.getAttribute('data-index'), 10);
                    if (isNaN(index) || !fields[index]) return;

                    if (action === 'remove') {
                        fields.splice(index, 1);
                        render();
                        return;
                    }

                    if (action === 'move-up' && index > 0) {
                        var temp = fields[index - 1];
                        fields[index - 1] = fields[index];
                        fields[index] = temp;
                        render();
                        return;
                    }

                    if (action === 'move-down' && index < fields.length - 1) {
                        var next = fields[index + 1];
                        fields[index + 1] = fields[index];
                        fields[index] = next;
                        render();
                    }
                });

                var form = builder.closest('form');
                if (form) {
                    form.addEventListener('submit', function(){
                        sync();
                    });
                }

                render();
            })();
            </script>

            <?php submit_button( __( 'Save Changes', 'mgm-manager-enhanced' ) ); ?>
        </form>
        <?php
    }

    private function render_control_center_settings_tab() {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mgm-control-card">
            <?php wp_nonce_field( 'mgm_control_save_settings' ); ?>
            <input type="hidden" name="action" value="mgm_control_save_settings" />
            <input type="hidden" name="return_tab" value="settings" />

            <h2><?php esc_html_e( 'Visual Settings', 'mgm-manager-enhanced' ); ?></h2>
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><label for="mgm_setting_accent_color"><?php esc_html_e( 'Accent color', 'mgm-manager-enhanced' ); ?></label></th>
                        <td>
                            <input type="color" id="mgm_setting_accent_color" name="mgm_settings[accent_color]" value="<?php echo esc_attr( $this->get_setting( 'accent_color' ) ); ?>" />
                            <p class="description"><?php esc_html_e( 'Used across public-facing buttons, highlights, and hero components.', 'mgm-manager-enhanced' ); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <?php submit_button( __( 'Save Changes', 'mgm-manager-enhanced' ) ); ?>
        </form>

        <div class="mgm-control-card">
            <h2><?php esc_html_e( 'Quick Links', 'mgm-manager-enhanced' ); ?></h2>
            <p><?php esc_html_e( 'Review incoming applications directly from these shortcuts.', 'mgm-manager-enhanced' ); ?></p>
            <div class="mgm-control-actions">
                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $this->doctor_cpt . '&page=mgm_pending_doctors' ) ); ?>"><?php esc_html_e( 'Pending Doctors', 'mgm-manager-enhanced' ); ?></a>
                <a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $this->clinic_cpt . '&page=mgm_pending_clinics' ) ); ?>"><?php esc_html_e( 'Pending Clinics', 'mgm-manager-enhanced' ); ?></a>
            </div>
        </div>
        <?php
    }

    private function render_control_center_clinics_tab() {
        $status_filter   = isset( $_GET['clinic_status'] ) ? sanitize_key( wp_unslash( $_GET['clinic_status'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $status_filter, $allowed_filters, true ) ) {
            $status_filter = 'pending';
        }

        $terms = get_terms( [
            'taxonomy'   => $this->taxonomy,
            'hide_empty' => false,
            'orderby'    => 'name',
        ] );

    private function core_css() {
        $accent = esc_attr( $this->accent );
        return "
        /* MGM Manager (Enhanced) core styles - updated for improved list layout */
        .mgm-wrap{max-width:1120px;margin:0 auto 48px;padding:clamp(16px,3vw,28px);padding-bottom:clamp(48px,8vw,88px);font-family:Inter,system-ui,Arial,Helvetica,sans-serif;color:#10273a;}
        .mgm-heading{color:{$accent};font-weight:800;margin-bottom:12px;font-size:clamp(26px,3vw,34px);line-height:1.1;}
        .mgm-intro{margin-bottom:18px;color:#42515a;font-size:16px;line-height:1.6;max-width:68ch;}
        .mgm-alert{margin-bottom:16px;padding:14px 16px;border-radius:12px;font-weight:600;background:#f6f9fb;color:#10273a;border:1px solid rgba(16,39,58,0.12);box-shadow:0 18px 32px rgba(16,39,58,0.08);}
        .mgm-alert--error{background:#fdecef;color:#7a1d1d;border-color:rgba(194,72,82,0.28);box-shadow:0 18px 32px rgba(122,29,29,0.12);}
        .mgm-alert--success{background:rgba(32,178,170,0.12);color:#064b46;border-color:rgba(32,178,170,0.28);}
        .mgm-alert--warning{background:#fff8e6;color:#6a3b00;border-color:rgba(234,173,44,0.36);}
        .mgm-alert ul{margin:8px 0 0 18px;padding:0;font-weight:500;}
        .mgm-alert ul li{margin-bottom:4px;}
        .mgm-apply-form{background:#fff;border:1px solid #e6ecef;border-radius:18px;padding:clamp(20px,3vw,32px);display:flex;flex-direction:column;gap:22px;box-shadow:0 26px 68px rgba(16,39,58,0.12);}
        .mgm-form-grid{display:flex;flex-wrap:wrap;gap:18px;}
        .mgm-form-field{flex:1 1 100%;display:flex;flex-direction:column;gap:6px;}
        .mgm-form-field--half{flex:1 1 calc(50% - 12px);min-width:240px;}
        @media(max-width:680px){ .mgm-form-field--half{flex-basis:100%;} }
        .mgm-form-label{font-weight:700;color:#0f2533;font-size:15px;}
        .mgm-input,.mgm-textarea,.mgm-select-field{padding:12px 14px;border-radius:10px;border:1px solid #dbe5ea;background:#fff;font-size:15px;color:#10273a;box-shadow:0 1px 0 rgba(16,39,58,0.04);transition:border-color .2s ease, box-shadow .2s ease;}
        .mgm-textarea{min-height:120px;resize:vertical;}
        .mgm-input:focus,.mgm-textarea:focus,.mgm-select-field:focus{outline:none;border-color:rgba(32,178,170,0.6);box-shadow:0 0 0 3px rgba(32,178,170,0.18);}
        .mgm-field-helper{font-size:13px;color:#5b707d;}
        .mgm-fieldset{border-top:1px solid #eef2f4;padding-top:16px;margin-top:6px;display:flex;flex-direction:column;gap:18px;}
        .mgm-fieldset:first-of-type{border-top:none;padding-top:0;margin-top:0;}
        .mgm-fieldset-title{font-size:18px;font-weight:800;color:#10273a;margin:0;}
        .mgm-fieldset-desc{font-size:14px;color:#42515a;margin:0;}
        .mgm-specialty-grid{display:flex;flex-direction:column;gap:12px;}
        .mgm-specialty-parent{border:1px solid #e6ecef;border-radius:12px;padding:12px;background:#f9fbfc;}
        .mgm-specialty-parent > label{display:flex;align-items:center;gap:10px;font-weight:700;color:#10273a;}
        .mgm-specialty-children{margin-top:10px;display:flex;flex-wrap:wrap;gap:8px;padding-left:4px;}
        .mgm-specialty-children label{display:inline-flex;align-items:center;gap:6px;font-size:13px;background:#f4f7f9;border-radius:999px;padding:6px 10px;}
        .mgm-new-special-block{display:flex;gap:10px;align-items:center;margin-top:8px;}
        .mgm-new-special-block input{flex:1 1 220px;}
        .mgm-location-list{display:flex;flex-direction:column;gap:10px;}
        .mgm-location-row{display:flex;gap:10px;align-items:center;}
        .mgm-location-row .mgm-input{flex:1;}
        .mgm-remove-location{background:transparent;border:none;color:#b71c1c;font-weight:700;cursor:pointer;padding:8px 10px;border-radius:8px;}
        .mgm-remove-location:hover,.mgm-remove-location:focus{background:rgba(183,28,28,0.08);}
        .mgm-add-location{align-self:flex-start;}
        .mgm-custom-field-grid{display:flex;flex-wrap:wrap;gap:18px;}
        .mgm-custom-field-grid .mgm-form-field{flex:1 1 280px;}
        .mgm-custom-field-grid .mgm-form-field.mgm-form-field--half{flex:1 1 calc(50% - 12px);}
        .mgm-form-note{font-size:13px;color:#5b707d;margin-top:-6px;}
        body.mgm-overlay-open{overflow:hidden;touch-action:none;}
        .mgm-success-overlay{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(6,18,28,0.82);backdrop-filter:blur(6px);z-index:100000;opacity:0;pointer-events:none;transition:opacity .35s ease;overflow:hidden;outline:none;}
        .mgm-success-overlay::before{content:'';position:absolute;inset:-20%;background:radial-gradient(circle at 20% 20%,rgba(32,178,170,0.32),transparent 55%),radial-gradient(circle at 80% 80%,rgba(255,255,255,0.14),transparent 60%);opacity:0;transition:opacity .45s ease;pointer-events:none;}
        .mgm-success-overlay.is-visible{opacity:1;pointer-events:auto;}
        .mgm-success-overlay.is-visible::before{opacity:1;}
        .mgm-success-overlay.is-hiding{opacity:0;pointer-events:none;}
        .mgm-success-panel{position:relative;background:#fff;border-radius:26px;padding:34px 30px;max-width:520px;width:100%;text-align:center;box-shadow:0 44px 96px rgba(16,39,58,0.24);overflow:hidden;transform:scale(.86) translateY(18px);opacity:0;z-index:1;}
        .mgm-success-overlay.is-visible .mgm-success-panel{animation:mgmSuccessPanelPop .6s cubic-bezier(0.16,1,0.3,1) forwards;}
        .mgm-success-overlay.is-hiding .mgm-success-panel{animation:none!important;transform:scale(.9) translateY(18px);opacity:0;transition:transform .32s ease, opacity .32s ease;}
        .mgm-success-panel-icon{width:72px;height:72px;border-radius:50%;margin:0 auto 16px;background:{$accent};display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;color:#fff;box-shadow:0 22px 48px rgba(32,178,170,0.42);}
        .mgm-success-overlay.is-visible .mgm-success-panel-icon{animation:mgmSuccessIconPulse 1.8s ease-in-out infinite alternate;}
        @media (prefers-reduced-motion:reduce){
            .mgm-success-overlay{transition:none;}
            .mgm-success-overlay::before{transition:none;}
            .mgm-success-overlay .mgm-success-panel{animation:none!important;transition:none!important;}
            .mgm-success-overlay .mgm-success-panel-icon{animation:none!important;}
        }
        .mgm-success-panel h3{margin:0 0 10px;font-size:24px;font-weight:800;color:#10273a;}
        .mgm-success-panel-copy{margin-top:12px;}
        .mgm-success-panel-copy p{margin:0 0 10px;color:#42515a;line-height:1.6;font-size:15px;}
        .mgm-success-close{margin-top:22px;}
        .mgm-success-close button{background:transparent;border:1px solid rgba(16,39,58,0.22);color:#10273a;font-weight:700;cursor:pointer;padding:10px 18px;border-radius:999px;}
        .mgm-success-close button:hover,.mgm-success-close button:focus{background:rgba(16,39,58,0.08);outline:none;}
        @keyframes mgmSuccessPanelPop{0%{transform:scale(.86) translateY(18px);opacity:0;}60%{transform:scale(1.04) translateY(-6px);opacity:1;}100%{transform:scale(1) translateY(0);opacity:1;}}
        @keyframes mgmSuccessIconPulse{0%{transform:scale(1);box-shadow:0 22px 48px rgba(32,178,170,0.42);}100%{transform:scale(1.08);box-shadow:0 30px 64px rgba(32,178,170,0.5);}}
        .mgm-result-count{color:#42515a;font-size:16px;margin:8px 0 12px 0;font-weight:600;}
        .mgm-directory{display:flex;flex-direction:column;gap:18px;}
        .mgm-search{width:100%;padding:14px 16px;border:1px solid #e6e6e6;border-radius:10px;font-size:15px;background:#fff;color:#10273a;box-shadow:0 1px 0 rgba(16,24,32,0.02);transition:border-color .2s ease, box-shadow .2s ease;}

        .mgm-select{padding:12px 16px;border:1px solid #e6e6e6;border-radius:10px;font-size:14px;background:#fff;color:{$accent};min-width:200px;max-width:100%;white-space:normal;line-height:1.4;transition:border-color .2s ease, box-shadow .2s ease;}
        .mgm-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;width:100%;margin-bottom:8px;}
        .mgm-filters > *{flex:1 1 200px;min-width:0;}
        .mgm-filters .mgm-select{flex:0 1 240px;}
        .mgm-filters .mgm-search{flex:1 1 280px;}
        @media(max-width:900px){
            .mgm-filters{gap:10px;}
            .mgm-filters .mgm-select{flex:1 1 220px;max-width:100%;}
        }
        @media(max-width:599px){
            .mgm-wrap{margin:0 auto 36px;}
            .mgm-directory{gap:16px;}
            .mgm-filters{flex-direction:column;align-items:stretch;margin-bottom:4px;}
            .mgm-filters > *{flex:1 1 auto;width:100%;}
        }
        .mgm-search:focus,
        .mgm-select:focus{outline:none;border-color:rgba(16,39,58,0.28);box-shadow:0 0 0 3px rgba(32,178,170,0.18);}

        .mgm-btn, .mgm-btn-submit{background:{$accent};color:#fff;border:none;padding:10px 14px;border-radius:8px;font-weight:800;cursor:pointer;font-size:14px;transition:transform .2s ease, box-shadow .2s ease;}
        .mgm-btn:hover, .mgm-btn:focus, .mgm-btn-submit:hover, .mgm-btn-submit:focus{transform:translateY(-1px);box-shadow:0 10px 20px rgba(16,39,58,0.12);}
        .mgm-btn-small{background:transparent;border:1px solid {$accent};padding:8px 10px;border-radius:8px;cursor:pointer;color:{$accent};font-size:13px;transition:color .2s ease, background .2s ease;}
        .mgm-btn-small:hover, .mgm-btn-small:focus{background:rgba(32,178,170,0.08);}

        .mgm-cards{display:grid;gap:clamp(16px,2.6vw,22px);grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:stretch;}
        @media(max-width:480px){ .mgm-cards{grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;} }

        .mgm-card{background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e6ecef;display:flex;flex-direction:column;box-shadow:0 8px 20px rgba(16,24,32,0.06);transition:transform .2s ease, box-shadow .2s ease;color:#10273a;min-height:100%;}
        @media(hover:hover){
            .mgm-card:hover{transform:translateY(-2px);box-shadow:0 14px 32px rgba(16,39,58,0.14);}
        }
        @media (prefers-reduced-motion: reduce){
            .mgm-card,
            .mgm-btn,
            .mgm-btn-submit,
            .mgm-btn-small,
            .mgm-success-panel,
            .mgm-success-panel-icon,
            .mgm-success-overlay{transition:none !important;animation:none !important;}
        }
        .mgm-photo{height:200px;background:#f7fafb;display:flex;align-items:center;justify-content:center;overflow:hidden;}
        .mgm-photo img,
        .mgm-horizontal-doctor-photo img {
            width:100%;
            height:200px;
            object-fit:cover;
            object-position:50% 30%;
            display:block;
        switch ( $status_filter ) {
            case 'all':
                $post_status = [ 'publish', 'pending', 'draft' ];
                break;
            case 'pending':
                $post_status = [ 'pending', 'draft' ];
                break;
            case 'draft':
                $post_status = 'draft';
                break;
            case 'publish':
            default:
                $post_status = 'publish';
                break;
        }

        $clinics = get_posts( [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => $post_status,
            'posts_per_page' => 50,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ] );

        ?>
        <div class="mgm-control-card">
            <h2><?php esc_html_e( 'Add New Clinic', 'mgm-manager-enhanced' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'mgm_control_add_clinic' ); ?>
                <input type="hidden" name="action" value="mgm_control_add_clinic" />
                <input type="hidden" name="return_tab" value="clinics" />
                <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />

                <div class="mgm-control-columns">
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_new_clinic_title"><strong><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_new_clinic_title" name="clinic_title" required />
                        </p>
                        <p>
                            <label for="mgm_new_clinic_status"><strong><?php esc_html_e( 'Status', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <select id="mgm_new_clinic_status" name="clinic_status">
                                <option value="pending" selected><?php esc_html_e( 'Pending review', 'mgm-manager-enhanced' ); ?></option>
                                <option value="draft"><?php esc_html_e( 'Draft', 'mgm-manager-enhanced' ); ?></option>
                                <option value="publish"><?php esc_html_e( 'Published', 'mgm-manager-enhanced' ); ?></option>
                            </select>
                        </p>
                        <p>
                            <label for="mgm_new_clinic_phone"><strong><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_new_clinic_phone" name="clinic_phone" />
                        </p>
                        <p>
                            <label for="mgm_new_clinic_website"><strong><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="url" class="regular-text" id="mgm_new_clinic_website" name="clinic_website" />
                        </p>
                    </div>
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_new_clinic_locations"><strong><?php esc_html_e( 'Locations', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_new_clinic_locations" name="clinic_locations"></textarea>
                            <span class="description"><?php esc_html_e( 'One location per line.', 'mgm-manager-enhanced' ); ?></span>
                        </p>
                        <p>
                            <strong><?php esc_html_e( 'Specialties', 'mgm-manager-enhanced' ); ?></strong><br />
                            <div class="mgm-specialty-checklist">
                                <?php
                                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                                    foreach ( $terms as $term ) {
                                        echo '<label><input type="checkbox" name="clinic_specialties[]" value="' . esc_attr( $term->term_id ) . '"> ' . esc_html( $term->name ) . '</label>';
                                    }
                                } else {
                                    echo '<span>' . esc_html__( 'No specialties defined yet.', 'mgm-manager-enhanced' ) . '</span>';
                                }
                                ?>
                            </div>
                            <p class="description"><?php printf( esc_html__( 'Select up to %d specialties.', 'mgm-manager-enhanced' ), self::MAX_SPECIALTIES_PER_CLINIC ); ?></p>
                        </p>
                        <p>
                            <label for="mgm_new_clinic_short"><strong><?php esc_html_e( 'Short description', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_new_clinic_short" name="clinic_short_description"></textarea>
                        </p>
                    </div>
                </div>

                <div class="mgm-control-actions">
                    <?php submit_button( __( 'Add Clinic', 'mgm-manager-enhanced' ), 'primary', 'submit', false ); ?>
                </div>
            </form>
        </div>

        <h2><?php esc_html_e( 'Existing Clinics', 'mgm-manager-enhanced' ); ?></h2>
        <?php
        $status_links = [
            'pending' => __( 'Pending', 'mgm-manager-enhanced' ),
            'publish' => __( 'Published', 'mgm-manager-enhanced' ),
            'draft'   => __( 'Drafts', 'mgm-manager-enhanced' ),
            'all'     => __( 'All', 'mgm-manager-enhanced' ),
        ];
        echo '<ul class="subsubsub">';
        $count = 0;
        foreach ( $status_links as $key => $label ) {
            $url   = add_query_arg( [ 'page' => 'mgm_manager_control', 'tab' => 'clinics', 'clinic_status' => $key ], admin_url( 'admin.php' ) );
            $class = $status_filter === $key ? ' class="current"' : '';
            echo '<li><a href="' . esc_url( $url ) . '"' . $class . '>' . esc_html( $label ) . '</a>';
            if ( ++$count < count( $status_links ) ) {
                echo ' | ';
            }
            echo '</li>';
        }
        echo '</ul>';

        if ( empty( $clinics ) ) {
            echo '<p>' . esc_html__( 'No clinics found for this filter.', 'mgm-manager-enhanced' ) . '</p>';
            return;
        }

        foreach ( $clinics as $clinic ) {
            $locations = get_post_meta( $clinic->ID, '_mgm_locations', true );
            if ( ! is_array( $locations ) ) {
                $locations = [];
            }
            $location_text = implode( "\n", $locations );
            $short_desc    = get_post_meta( $clinic->ID, '_mgm_short_description', true );
            $phone         = get_post_meta( $clinic->ID, '_mgm_phone', true );
            $website       = get_post_meta( $clinic->ID, '_mgm_website', true );
            $selected_terms = wp_get_post_terms( $clinic->ID, $this->taxonomy, [ 'fields' => 'ids' ] );
            if ( is_wp_error( $selected_terms ) ) {
                $selected_terms = [];
            }

            echo '<div class="mgm-control-card">';
            echo '<h2>' . esc_html( get_the_title( $clinic->ID ) ) . ' <span style="font-size:12px;font-weight:normal;color:#555;">(' . esc_html( ucfirst( $clinic->post_status ) ) . ')</span></h2>';

            ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'mgm_control_update_clinic_' . $clinic->ID ); ?>
                <input type="hidden" name="action" value="mgm_control_update_clinic" />
                <input type="hidden" name="return_tab" value="clinics" />
                <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />

                <div class="mgm-control-columns">
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_clinic_title_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Clinic name', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_clinic_title_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_title" value="<?php echo esc_attr( get_the_title( $clinic->ID ) ); ?>" required />
                        </p>
                        <p>
                            <label for="mgm_clinic_status_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Status', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <select id="mgm_clinic_status_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_status">
                                <option value="pending" <?php selected( $clinic->post_status, 'pending' ); ?>><?php esc_html_e( 'Pending review', 'mgm-manager-enhanced' ); ?></option>
                                <option value="draft" <?php selected( $clinic->post_status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'mgm-manager-enhanced' ); ?></option>
                                <option value="publish" <?php selected( $clinic->post_status, 'publish' ); ?>><?php esc_html_e( 'Published', 'mgm-manager-enhanced' ); ?></option>
                            </select>
                        </p>
                        <p>
                            <label for="mgm_clinic_phone_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="text" class="regular-text" id="mgm_clinic_phone_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_phone" value="<?php echo esc_attr( $phone ); ?>" />
                        </p>
                        <p>
                            <label for="mgm_clinic_website_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Website', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <input type="url" class="regular-text" id="mgm_clinic_website_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_website" value="<?php echo esc_attr( $website ); ?>" />
                        </p>
                    </div>
                    <div class="mgm-col">
                        <p>
                            <label for="mgm_clinic_locations_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Locations', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_clinic_locations_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_locations"><?php echo esc_textarea( $location_text ); ?></textarea>
                            <span class="description"><?php esc_html_e( 'One location per line.', 'mgm-manager-enhanced' ); ?></span>
                        </p>
                        <p>
                            <strong><?php esc_html_e( 'Specialties', 'mgm-manager-enhanced' ); ?></strong><br />
                            <div class="mgm-specialty-checklist">
                                <?php
                                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                                    foreach ( $terms as $term ) {
                                        echo '<label><input type="checkbox" name="clinic_specialties[]" value="' . esc_attr( $term->term_id ) . '" ' . checked( in_array( $term->term_id, $selected_terms, true ), true, false ) . '> ' . esc_html( $term->name ) . '</label>';
                                    }
                                } else {
                                    echo '<span>' . esc_html__( 'No specialties defined yet.', 'mgm-manager-enhanced' ) . '</span>';
                                }
                                ?>
                            </div>
                            <p class="description"><?php printf( esc_html__( 'Select up to %d specialties.', 'mgm-manager-enhanced' ), self::MAX_SPECIALTIES_PER_CLINIC ); ?></p>
                        </p>
                        <p>
                            <label for="mgm_clinic_short_<?php echo esc_attr( $clinic->ID ); ?>"><strong><?php esc_html_e( 'Short description', 'mgm-manager-enhanced' ); ?></strong></label><br />
                            <textarea class="large-text" rows="3" id="mgm_clinic_short_<?php echo esc_attr( $clinic->ID ); ?>" name="clinic_short_description"><?php echo esc_textarea( $short_desc ); ?></textarea>
                        </p>
                    </div>
                </div>

                <div class="mgm-control-actions">
                    <?php submit_button( __( 'Save Clinic', 'mgm-manager-enhanced' ), 'primary', 'submit', false ); ?>
                </div>
            </form>

            <div class="mgm-control-actions">
                <?php if ( 'publish' !== $clinic->post_status ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'mgm_control_approve_clinic_' . $clinic->ID ); ?>
                        <input type="hidden" name="action" value="mgm_control_approve_clinic" />
                        <input type="hidden" name="return_tab" value="clinics" />
                        <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                        <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />
                        <?php submit_button( __( 'Approve Clinic', 'mgm-manager-enhanced' ), 'secondary', 'submit', false ); ?>
                    </form>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Move this clinic to the trash?', 'mgm-manager-enhanced' ) ); ?>');">
                    <?php wp_nonce_field( 'mgm_control_delete_clinic_' . $clinic->ID ); ?>
                    <input type="hidden" name="action" value="mgm_control_delete_clinic" />
                    <input type="hidden" name="return_tab" value="clinics" />
                    <input type="hidden" name="clinic_id" value="<?php echo esc_attr( $clinic->ID ); ?>" />
                    <input type="hidden" name="current_filter" value="<?php echo esc_attr( $status_filter ); ?>" />
                    <?php submit_button( __( 'Move to Trash', 'mgm-manager-enhanced' ), 'delete', 'submit', false ); ?>
                </form>
            </div>
            <?php
            echo '</div>';
        }
    }

    public function handle_control_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        check_admin_referer( 'mgm_control_save_settings' );

        $input = isset( $_POST['mgm_settings'] ) ? (array) wp_unslash( $_POST['mgm_settings'] ) : [];
        $sanitized = $this->sanitize_settings_input( $input );
        update_option( $this->settings_option_key, $sanitized );

        $this->settings = wp_parse_args( $sanitized, $this->get_default_settings() );
        $accent = isset( $this->settings['accent_color'] ) ? sanitize_hex_color( $this->settings['accent_color'] ) : '';
        if ( $accent ) {
            $this->accent                    = $accent;
            $this->settings['accent_color'] = $accent;
        } else {
            $default_accent                  = $this->get_default_settings()['accent_color'];
            $this->accent                    = $default_accent;
            $this->settings['accent_color'] = $default_accent;
        }

        $tab = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'shortcodes';

        $this->redirect_control_center( [
            'tab'     => $tab,
            'updated' => '1',
        ] );
    }

    public function handle_control_add_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        check_admin_referer( 'mgm_control_add_clinic' );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $title = isset( $_POST['clinic_title'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_title'] ) ) : '';
        if ( '' === $title ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'missing_title',
            ] );
        }

        $status         = isset( $_POST['clinic_status'] ) ? sanitize_key( wp_unslash( $_POST['clinic_status'] ) ) : 'pending';
        $allowed_status = [ 'pending', 'draft', 'publish' ];
        if ( ! in_array( $status, $allowed_status, true ) ) {
            $status = 'pending';
        }

        $phone      = isset( $_POST['clinic_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_phone'] ) ) : '';
        $website    = isset( $_POST['clinic_website'] ) ? esc_url_raw( wp_unslash( $_POST['clinic_website'] ) ) : '';
        $short_desc = isset( $_POST['clinic_short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_short_description'] ) ) : '';
        $locations_raw = isset( $_POST['clinic_locations'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_locations'] ) ) : '';
        $locations = array_filter( array_map( 'trim', preg_split( '/\r?\n/', $locations_raw ) ) );

        $term_ids = [];
        if ( isset( $_POST['clinic_specialties'] ) ) {
            $raw_terms = (array) wp_unslash( $_POST['clinic_specialties'] );
            $term_ids  = array_filter( array_map( 'intval', $raw_terms ) );
            $term_ids  = $this->enforce_clinic_specialty_limit( $term_ids );
        }

        $post_id = wp_insert_post( [
            'post_type'   => $this->clinic_cpt,
            'post_status' => $status,
            'post_title'  => $title,
        ] );

        if ( ! $post_id || is_wp_error( $post_id ) ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'save_failed',
            ] );
        }

        update_post_meta( $post_id, '_mgm_phone', $phone );
        update_post_meta( $post_id, '_mgm_website', $website );
        update_post_meta( $post_id, '_mgm_short_description', $short_desc );
        update_post_meta( $post_id, '_mgm_locations', $locations );
        wp_set_post_terms( $post_id, $term_ids, $this->taxonomy );

        $this->redirect_control_center( [
            'tab'           => 'clinics',
            'clinic_status' => $filter,
            'added'         => '1',
        ] );
    }

    public function handle_control_update_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_update_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $title = isset( $_POST['clinic_title'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_title'] ) ) : '';
        if ( '' === $title ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'missing_title',
            ] );
        }

        @media(max-width:480px){
            .mgm-wrap { padding:18px 12px 56px; margin:0 auto 28px; }
            .mgm-heading { font-size:24px; }
            .mgm-photo img, .mgm-horizontal-doctor-photo img { height:160px; object-position:50% 35%; }
            .mgm-clinic-logo-small, .mgm-clinic-small-logo { width:64px; height:64px; }
            .mgm-horizontal-clinic-card, .mgm-horizontal-doctor-card { width:220px; min-height:200px; }
        $status         = isset( $_POST['clinic_status'] ) ? sanitize_key( wp_unslash( $_POST['clinic_status'] ) ) : 'pending';
        $allowed_status = [ 'pending', 'draft', 'publish' ];
        if ( ! in_array( $status, $allowed_status, true ) ) {
            $status = 'pending';
        }

        $phone      = isset( $_POST['clinic_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['clinic_phone'] ) ) : '';
        $website    = isset( $_POST['clinic_website'] ) ? esc_url_raw( wp_unslash( $_POST['clinic_website'] ) ) : '';
        $short_desc = isset( $_POST['clinic_short_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_short_description'] ) ) : '';
        $locations_raw = isset( $_POST['clinic_locations'] ) ? sanitize_textarea_field( wp_unslash( $_POST['clinic_locations'] ) ) : '';
        $locations = array_filter( array_map( 'trim', preg_split( '/\r?\n/', $locations_raw ) ) );

        $term_ids = [];
        if ( isset( $_POST['clinic_specialties'] ) ) {
            $raw_terms = (array) wp_unslash( $_POST['clinic_specialties'] );
            $term_ids  = array_filter( array_map( 'intval', $raw_terms ) );
            $term_ids  = $this->enforce_clinic_specialty_limit( $term_ids );
        }

        $updated = wp_update_post( [
            'ID'          => $clinic_id,
            'post_title'  => $title,
            'post_status' => $status,
        ], true );

        if ( is_wp_error( $updated ) ) {
            $this->redirect_control_center( [
                'tab'           => 'clinics',
                'clinic_status' => $filter,
                'error'         => 'save_failed',
            ] );
        }

        update_post_meta( $clinic_id, '_mgm_phone', $phone );
        update_post_meta( $clinic_id, '_mgm_website', $website );
        update_post_meta( $clinic_id, '_mgm_short_description', $short_desc );
        update_post_meta( $clinic_id, '_mgm_locations', $locations );
        wp_set_post_terms( $clinic_id, $term_ids, $this->taxonomy );

        $this->redirect_control_center( [
            'tab'            => 'clinics',
            'clinic_status'  => $filter,
            'clinic_updated' => '1',
        ] );
    }

    public function handle_control_delete_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_delete_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        wp_trash_post( $clinic_id );

        $this->redirect_control_center( [
            'tab'            => 'clinics',
            'clinic_status'  => $filter,
            'clinic_deleted' => '1',
        ] );
    }

    public function handle_control_approve_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $clinic_id = isset( $_POST['clinic_id'] ) ? intval( wp_unslash( $_POST['clinic_id'] ) ) : 0;
        if ( ! $clinic_id || $this->clinic_cpt !== get_post_type( $clinic_id ) ) {
            $this->redirect_control_center( [
                'tab'   => 'clinics',
                'error' => 'clinic_not_found',
            ] );
        }

        check_admin_referer( 'mgm_control_approve_clinic_' . $clinic_id );

        $filter = isset( $_POST['current_filter'] ) ? sanitize_key( wp_unslash( $_POST['current_filter'] ) ) : 'pending';
        $allowed_filters = [ 'pending', 'publish', 'draft', 'all' ];
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'pending';
        }

        $this->publish_clinic_with_associated( $clinic_id );

        $this->redirect_control_center( [
            'tab'             => 'clinics',
            'clinic_status'   => $filter,
            'clinic_approved' => '1',
        ] );
    }


    public function clinic_meta_box_cb( $post ) {
        wp_nonce_field( self::NONCE_SAVE_CLINIC_META, 'mgm_clinic_meta_nonce' );
        $locations   = get_post_meta( $post->ID, '_mgm_locations', true );
        if ( ! is_array( $locations ) ) $locations = [];
        $phone       = get_post_meta( $post->ID, '_mgm_phone', true );
        $website     = get_post_meta( $post->ID, '_mgm_website', true );
        $description = get_post_meta( $post->ID, '_mgm_short_description', true );
        ?>
        <p style="display:flex;gap:8px;"><span style="flex:1;"><label><?php esc_html_e( 'Phone', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="text" name="mgm_phone" value="<?php echo esc_attr( $phone ); ?>" style="width:100%;"></span>
            <span style="flex:1;"><label><?php esc_html_e( 'Website (full URL)', 'mgm-manager-enhanced' ); ?></label><br/>
            <input type="url" name="mgm_website" value="<?php echo esc_attr( $website ); ?>" style="width:100%;"></span></p>

        <p><label><?php esc_html_e( 'Short Description', 'mgm-manager-enhanced' ); ?></label><br/>
            <textarea name="mgm_short_description" rows="4" style="width:100%;"><?php echo esc_textarea( $description ); ?></textarea></p>

        <p><strong><?php esc_html_e( 'Locations / Branches', 'mgm-manager-enhanced' ); ?></strong>
            <div id="mgm-admin-locations">
                <?php
                if ( empty( $locations ) ) $locations = [''];
                foreach ( $locations as $index => $loc ) {
                    $removeBtn = $index === 0 ? '' : ' <button class="button mgm-remove-loc" type="button">Remove</button>';
                    printf(
                        '<div style="margin-bottom:8px;"><input type="text" name="mgm_locations[]" value="%s" style="width:80%%;" />%s</div>',
                        esc_attr( $loc ),
                        $removeBtn
                    );
                }
                ?>
            </div>
            <p><button id="mgm-admin-add-loc" class="button" type="button">＋ <?php esc_html_e( 'Add location', 'mgm-manager-enhanced' ); ?></button></p>
        </p>

        <p><strong><?php esc_html_e( 'Logo / Image', 'mgm-manager-enhanced' ); ?></strong><br/>
            <?php
            if ( has_post_thumbnail( $post->ID ) ) {
                echo get_the_post_thumbnail( $post->ID, [120,120] );
            } else {
                echo '<div style="height:80px;width:80px;background:#f4f6f9;border-radius:8px;display:inline-block;"></div>';
            }
            ?>
            <br/><input type="file" name="mgm_replace_logo" accept="image/*"></p>

        <script>
        (function(){
            document.addEventListener('click', function(e){
                if (!e.target) return;
                if (e.target.id === 'mgm-admin-add-loc') {
                    e.preventDefault();
                    var wrapper = document.getElementById('mgm-admin-locations');
                    var div = document.createElement('div');
                    div.innerHTML = '<input type="text" name="mgm_locations[]" value="" style="width:80%;"/> <button class="button mgm-remove-loc" type="button">Remove</button>';
                    wrapper.appendChild(div);
                }
                if (e.target.classList && e.target.classList.contains('mgm-remove-loc')) {
                    e.preventDefault();
                    var parent = e.target.parentNode;
                    if (parent) parent.parentNode.removeChild(parent);
                }
            });
        })();
        </script>
        <?php
    }

    /**
     * Save meta for doctors and clinics.
     *
     * @param int $post_id
     * @param WP_Post|null $post
     */
    public function save_meta( $post_id, $post = null ) {
        if ( ! $post ) {
            $post = get_post( $post_id );
            if ( ! $post ) return;
        }

        $post_type = $post->post_type;

        // Prevent autosave and unauthorized edits early
        if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        // Doctors
        if ( $post_type === $this->doctor_cpt ) {
            // Primary meta block
            if ( isset( $_POST['mgm_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgm_meta_nonce'] ) ), self::NONCE_SAVE_DOCTOR_META ) ) {
                $fields = [
                    'mgm_clinic'   => '_mgm_clinic',
                    'mgm_phone'    => '_mgm_phone',
                    'mgm_email'    => '_mgm_email',
                    'mgm_website'  => '_mgm_website',
                    'mgm_location' => '_mgm_location',
                    'mgm_description' => '_mgm_description',
                ];
                foreach ( $fields as $input => $meta_key ) {
                    if ( isset( $_POST[ $input ] ) ) {
                        $raw = wp_unslash( $_POST[ $input ] );
                        if ( $input === 'mgm_description' ) {
                            $value = sanitize_textarea_field( $raw );
                        } elseif ( $input === 'mgm_email' ) {
                            $value = sanitize_email( $raw );
                        } elseif ( $input === 'mgm_website' ) {
                            $value = esc_url_raw( $raw );
                        } else {
                            $value = sanitize_text_field( $raw );
                        }
                        update_post_meta( $post_id, $meta_key, $value );
                    }
                }

                if ( ! empty( $_FILES['mgm_replace_image']['name'] ) ) {
                    if ( ! function_exists( 'media_handle_upload' ) ) {
                        require_once( ABSPATH . 'wp-admin/includes/file.php' );
                        require_once( ABSPATH . 'wp-admin/includes/image.php' );
                        require_once( ABSPATH . 'wp-admin/includes/media.php' );
                    }

                    $file = $_FILES['mgm_replace_image'];
                    if ( isset( $file['type'] ) && strpos( $file['type'], 'image' ) !== false ) {
                        $attach_id = media_handle_upload( 'mgm_replace_image', $post_id );
                        if ( ! is_wp_error( $attach_id ) ) {
                            set_post_thumbnail( $post_id, $attach_id );
                        }
                    }
                }
            }

            // Assigned clinics meta (side box)
            if ( isset( $_POST['mgm_doctor_clinic_nonce_field'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgm_doctor_clinic_nonce_field'] ) ), self::NONCE_DOCTOR_CLINIC ) ) {
                $new = [];
                if ( ! empty( $_POST['mgm_clinic_ids'] ) && is_array( $_POST['mgm_clinic_ids'] ) ) {
                    foreach ( $_POST['mgm_clinic_ids'] as $cid ) {
                        $cid = intval( $cid );
                        if ( $cid > 0 ) $new[] = $cid;
                    }
                }

                $old = get_post_meta( $post_id, '_mgm_clinic_ids', true );
                if ( ! is_array( $old ) ) $old = [];

                update_post_meta( $post_id, '_mgm_clinic_ids', $new );

                // Remove reverse relations from removed clinics
                $removed = array_diff( $old, $new );
                foreach ( $removed as $rc ) {
                    $doctors = get_post_meta( $rc, '_mgm_doctor_ids', true );
                    if ( is_array( $doctors ) ) {
                        $doctors = array_values( array_diff( $doctors, [ $post_id ] ) );
                        if ( empty( $doctors ) ) delete_post_meta( $rc, '_mgm_doctor_ids' );
                        else update_post_meta( $rc, '_mgm_doctor_ids', $doctors );
                    }
                }

                // Add reverse relations for added clinics
                $added = array_diff( $new, $old );
                foreach ( $added as $ac ) {
                    $doctors = get_post_meta( $ac, '_mgm_doctor_ids', true );
                    if ( ! is_array( $doctors ) ) $doctors = [];
                    if ( ! in_array( $post_id, $doctors, true ) ) {
                        $doctors[] = $post_id;
                        update_post_meta( $ac, '_mgm_doctor_ids', $doctors );
                    }
                }
            }

            // Save doctor specialty (single)
            if ( isset( $_POST['mgm_specialty_single'] ) ) {
                $val = sanitize_text_field( wp_unslash( $_POST['mgm_specialty_single'] ) );
                if ( $val === '__none' || $val === '' ) {
                    wp_set_post_terms( $post_id, [], $this->taxonomy );
                } elseif ( $val === '__other' && ! empty( $_POST['mgm_specialty_other'] ) ) {
                    $other = sanitize_text_field( wp_unslash( $_POST['mgm_specialty_other'] ) );
                    $exist = term_exists( $other, $this->taxonomy );
                    if ( $exist ) $term_id = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                    else {
                        $created = wp_insert_term( $other, $this->taxonomy );
                        $term_id = ! is_wp_error( $created ) && isset( $created['term_id'] ) ? intval( $created['term_id'] ) : 0;
                    }
                    if ( $term_id ) wp_set_post_terms( $post_id, [ $term_id ], $this->taxonomy );
                } elseif ( is_numeric( $val ) ) {
                    wp_set_post_terms( $post_id, [ intval( $val ) ], $this->taxonomy );
                } else {
                    $exist = term_exists( $val, $this->taxonomy );
                    if ( $exist ) $term_id = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                    else {
                        $created = wp_insert_term( sanitize_text_field( $val ), $this->taxonomy );
                        $term_id = ! is_wp_error( $created ) && isset( $created['term_id'] ) ? intval( $created['term_id'] ) : 0;
                    }
                    if ( ! empty( $term_id ) ) wp_set_post_terms( $post_id, [ $term_id ], $this->taxonomy );
                }
            }
        }

        // Clinics
        if ( $post_type === $this->clinic_cpt ) {
            if ( isset( $_POST['mgm_clinic_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgm_clinic_meta_nonce'] ) ), self::NONCE_SAVE_CLINIC_META ) ) {
                $locations = [];
                if ( ! empty( $_POST['mgm_locations'] ) && is_array( $_POST['mgm_locations'] ) ) {
                    foreach ( $_POST['mgm_locations'] as $loc ) {
                        $loc = sanitize_text_field( wp_unslash( $loc ) );
                        if ( $loc !== '' ) $locations[] = $loc;
                    }
                }
                update_post_meta( $post_id, '_mgm_locations', $locations );

                if ( isset( $_POST['mgm_phone'] ) ) update_post_meta( $post_id, '_mgm_phone', sanitize_text_field( wp_unslash( $_POST['mgm_phone'] ) ) );
                if ( isset( $_POST['mgm_website'] ) ) update_post_meta( $post_id, '_mgm_website', esc_url_raw( wp_unslash( $_POST['mgm_website'] ) ) );
                if ( isset( $_POST['mgm_short_description'] ) ) update_post_meta( $post_id, '_mgm_short_description', sanitize_textarea_field( wp_unslash( $_POST['mgm_short_description'] ) ) );

                if ( ! empty( $_FILES['mgm_replace_logo']['name'] ) ) {
                    if ( ! function_exists( 'media_handle_upload' ) ) {
                        require_once( ABSPATH . 'wp-admin/includes/file.php' );
                        require_once( ABSPATH . 'wp-admin/includes/image.php' );
                        require_once( ABSPATH . 'wp-admin/includes/media.php' );
                    }

                    $file = $_FILES['mgm_replace_logo'];
                    if ( isset( $file['type'] ) && strpos( $file['type'], 'image' ) !== false ) {
                        $attach_id = media_handle_upload( 'mgm_replace_logo', $post_id );
                        if ( ! is_wp_error( $attach_id ) ) {
                            set_post_thumbnail( $post_id, $attach_id );
                        }
                    }
                }
            }
        }
    }

    /* ---------------------------
       Assets: CSS & JS
       --------------------------- */

    public function enqueue_assets() {
        // Register and inline core CSS & JS only if shortcodes/widgets are present on the page
        // This is a best-effort check; shortcodes may be added dynamically — still safe to enqueue globally.
        wp_register_style( 'mgm-manager-enhanced-style', false );
        wp_enqueue_style( 'mgm-manager-enhanced-style' );
        wp_add_inline_style( 'mgm-manager-enhanced-style', $this->core_css() );

        wp_register_script( 'mgm-manager-enhanced-js', false );
        wp_enqueue_script( 'mgm-manager-enhanced-js' );
        wp_add_inline_script( 'mgm-manager-enhanced-js', $this->core_js() );

        // Provide specialties list (id/name) for front-end dynamic doctor blocks
        $all_terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false ] );
        $terms_arr = [];
        if ( ! is_wp_error( $all_terms ) ) {
            foreach ( $all_terms as $t ) {
                $terms_arr[] = [ 'id' => intval( $t->term_id ), 'name' => $t->name, 'parent' => intval( $t->parent ) ];
            }
        }

        wp_localize_script( 'mgm-manager-enhanced-js', 'mgmManager', [
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'mgm_manager_nonce' ),
            'specialties' => $terms_arr,
            'max_specialties' => intval( self::MAX_SPECIALTIES_PER_CLINIC ),
        ] );
    }

    private function core_css() {
        $accent = esc_attr( $this->accent );
        return "
        /* MGM Manager (Enhanced) core styles - updated for improved list layout */
        .mgm-wrap{max-width:1120px;margin:0 auto 48px;padding:clamp(16px,3vw,28px);padding-bottom:clamp(48px,8vw,88px);font-family:Inter,system-ui,Arial,Helvetica,sans-serif;color:#10273a;}
        .mgm-heading{color:{$accent};font-weight:800;margin-bottom:12px;font-size:clamp(26px,3vw,34px);line-height:1.1;}
        .mgm-intro{margin-bottom:18px;color:#42515a;font-size:16px;line-height:1.6;max-width:68ch;}
        .mgm-alert{margin-bottom:16px;padding:14px 16px;border-radius:12px;font-weight:600;background:#f6f9fb;color:#10273a;border:1px solid rgba(16,39,58,0.12);box-shadow:0 18px 32px rgba(16,39,58,0.08);}
        .mgm-alert--error{background:#fdecef;color:#7a1d1d;border-color:rgba(194,72,82,0.28);box-shadow:0 18px 32px rgba(122,29,29,0.12);}
        .mgm-alert--success{background:rgba(32,178,170,0.12);color:#064b46;border-color:rgba(32,178,170,0.28);}
        .mgm-alert--warning{background:#fff8e6;color:#6a3b00;border-color:rgba(234,173,44,0.36);}
        .mgm-alert ul{margin:8px 0 0 18px;padding:0;font-weight:500;}
        .mgm-alert ul li{margin-bottom:4px;}
        .mgm-apply-form{background:#fff;border:1px solid #e6ecef;border-radius:18px;padding:clamp(20px,3vw,32px);display:flex;flex-direction:column;gap:22px;box-shadow:0 26px 68px rgba(16,39,58,0.12);}
        .mgm-form-grid{display:flex;flex-wrap:wrap;gap:18px;}
        .mgm-form-field{flex:1 1 100%;display:flex;flex-direction:column;gap:6px;}
        .mgm-form-field--half{flex:1 1 calc(50% - 12px);min-width:240px;}
        @media(max-width:680px){ .mgm-form-field--half{flex-basis:100%;} }
        .mgm-form-label{font-weight:700;color:#0f2533;font-size:15px;}
        .mgm-input,.mgm-textarea,.mgm-select-field{padding:12px 14px;border-radius:10px;border:1px solid #dbe5ea;background:#fff;font-size:15px;color:#10273a;box-shadow:0 1px 0 rgba(16,39,58,0.04);transition:border-color .2s ease, box-shadow .2s ease;}
        .mgm-textarea{min-height:120px;resize:vertical;}
        .mgm-input:focus,.mgm-textarea:focus,.mgm-select-field:focus{outline:none;border-color:rgba(32,178,170,0.6);box-shadow:0 0 0 3px rgba(32,178,170,0.18);}
        .mgm-field-helper{font-size:13px;color:#5b707d;}
        .mgm-fieldset{border-top:1px solid #eef2f4;padding-top:16px;margin-top:6px;display:flex;flex-direction:column;gap:18px;}
        .mgm-fieldset:first-of-type{border-top:none;padding-top:0;margin-top:0;}
        .mgm-fieldset-title{font-size:18px;font-weight:800;color:#10273a;margin:0;}
        .mgm-fieldset-desc{font-size:14px;color:#42515a;margin:0;}
        .mgm-specialty-grid{display:flex;flex-direction:column;gap:12px;}
        .mgm-specialty-parent{border:1px solid #e6ecef;border-radius:12px;padding:12px;background:#f9fbfc;}
        .mgm-specialty-parent > label{display:flex;align-items:center;gap:10px;font-weight:700;color:#10273a;}
        .mgm-specialty-children{margin-top:10px;display:flex;flex-wrap:wrap;gap:8px;padding-left:4px;}
        .mgm-specialty-children label{display:inline-flex;align-items:center;gap:6px;font-size:13px;background:#f4f7f9;border-radius:999px;padding:6px 10px;}
        .mgm-new-special-block{display:flex;gap:10px;align-items:center;margin-top:8px;}
        .mgm-new-special-block input{flex:1 1 220px;}
        .mgm-location-list{display:flex;flex-direction:column;gap:10px;}
        .mgm-location-row{display:flex;gap:10px;align-items:center;}
        .mgm-location-row .mgm-input{flex:1;}
        .mgm-remove-location{background:transparent;border:none;color:#b71c1c;font-weight:700;cursor:pointer;padding:8px 10px;border-radius:8px;}
        .mgm-remove-location:hover,.mgm-remove-location:focus{background:rgba(183,28,28,0.08);}
        .mgm-add-location{align-self:flex-start;}
        .mgm-custom-field-grid{display:flex;flex-wrap:wrap;gap:18px;}
        .mgm-custom-field-grid .mgm-form-field{flex:1 1 280px;}
        .mgm-custom-field-grid .mgm-form-field.mgm-form-field--half{flex:1 1 calc(50% - 12px);}
        .mgm-form-note{font-size:13px;color:#5b707d;margin-top:-6px;}
        body.mgm-overlay-open{overflow:hidden;touch-action:none;}
        .mgm-success-overlay{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(6,18,28,0.82);backdrop-filter:blur(6px);z-index:100000;opacity:0;pointer-events:none;transition:opacity .35s ease;overflow:hidden;outline:none;}
        .mgm-success-overlay::before{content:'';position:absolute;inset:-20%;background:radial-gradient(circle at 20% 20%,rgba(32,178,170,0.32),transparent 55%),radial-gradient(circle at 80% 80%,rgba(255,255,255,0.14),transparent 60%);opacity:0;transition:opacity .45s ease;pointer-events:none;}
        .mgm-success-overlay.is-visible{opacity:1;pointer-events:auto;}
        .mgm-success-overlay.is-visible::before{opacity:1;}
        .mgm-success-overlay.is-hiding{opacity:0;pointer-events:none;}
        .mgm-success-panel{position:relative;background:#fff;border-radius:26px;padding:34px 30px;max-width:520px;width:100%;text-align:center;box-shadow:0 44px 96px rgba(16,39,58,0.24);overflow:hidden;transform:scale(.86) translateY(18px);opacity:0;z-index:1;}
        .mgm-success-overlay.is-visible .mgm-success-panel{animation:mgmSuccessPanelPop .6s cubic-bezier(0.16,1,0.3,1) forwards;}
        .mgm-success-overlay.is-hiding .mgm-success-panel{animation:none!important;transform:scale(.9) translateY(18px);opacity:0;transition:transform .32s ease, opacity .32s ease;}
        .mgm-success-panel-icon{width:72px;height:72px;border-radius:50%;margin:0 auto 16px;background:{$accent};display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;color:#fff;box-shadow:0 22px 48px rgba(32,178,170,0.42);}
        .mgm-success-overlay.is-visible .mgm-success-panel-icon{animation:mgmSuccessIconPulse 1.8s ease-in-out infinite alternate;}
        @media (prefers-reduced-motion:reduce){
            .mgm-success-overlay{transition:none;}
            .mgm-success-overlay::before{transition:none;}
            .mgm-success-overlay .mgm-success-panel{animation:none!important;transition:none!important;}
            .mgm-success-overlay .mgm-success-panel-icon{animation:none!important;}
        }
        .mgm-success-panel h3{margin:0 0 10px;font-size:24px;font-weight:800;color:#10273a;}
        .mgm-success-panel-copy{margin-top:12px;}
        .mgm-success-panel-copy p{margin:0 0 10px;color:#42515a;line-height:1.6;font-size:15px;}
        .mgm-success-close{margin-top:22px;}
        .mgm-success-close button{background:transparent;border:1px solid rgba(16,39,58,0.22);color:#10273a;font-weight:700;cursor:pointer;padding:10px 18px;border-radius:999px;}
        .mgm-success-close button:hover,.mgm-success-close button:focus{background:rgba(16,39,58,0.08);outline:none;}
        @keyframes mgmSuccessPanelPop{0%{transform:scale(.86) translateY(18px);opacity:0;}60%{transform:scale(1.04) translateY(-6px);opacity:1;}100%{transform:scale(1) translateY(0);opacity:1;}}
        @keyframes mgmSuccessIconPulse{0%{transform:scale(1);box-shadow:0 22px 48px rgba(32,178,170,0.42);}100%{transform:scale(1.08);box-shadow:0 30px 64px rgba(32,178,170,0.5);}}
        .mgm-result-count{color:#42515a;font-size:16px;margin:8px 0 12px 0;font-weight:600;}
        .mgm-directory{display:flex;flex-direction:column;gap:18px;}
        .mgm-search{width:100%;padding:14px 16px;border:1px solid #e6e6e6;border-radius:10px;font-size:15px;background:#fff;color:#10273a;box-shadow:0 1px 0 rgba(16,24,32,0.02);transition:border-color .2s ease, box-shadow .2s ease;}

        .mgm-select{padding:12px 16px;border:1px solid #e6e6e6;border-radius:10px;font-size:14px;background:#fff;color:{$accent};min-width:200px;max-width:100%;white-space:normal;line-height:1.4;transition:border-color .2s ease, box-shadow .2s ease;}
        .mgm-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;width:100%;margin-bottom:8px;}
        .mgm-filters > *{flex:1 1 200px;min-width:0;}
        .mgm-filters .mgm-select{flex:0 1 240px;}
        .mgm-filters .mgm-search{flex:1 1 280px;}
        @media(max-width:900px){
            .mgm-filters{gap:10px;}
            .mgm-filters .mgm-select{flex:1 1 220px;max-width:100%;}
        }
        @media(max-width:599px){
            .mgm-wrap{margin:0 auto 36px;}
            .mgm-directory{gap:16px;}
            .mgm-filters{flex-direction:column;align-items:stretch;margin-bottom:4px;}
            .mgm-filters > *{flex:1 1 auto;width:100%;}
        }
        .mgm-search:focus,
        .mgm-select:focus{outline:none;border-color:rgba(16,39,58,0.28);box-shadow:0 0 0 3px rgba(32,178,170,0.18);}
        .mgm-wrap{max-width:1180px;margin:28px auto;padding:18px;font-family:Inter,system-ui,Arial,Helvetica,sans-serif;color:#10273a;padding-bottom:80px;}
        .mgm-heading{color:{$accent};font-weight:800;margin-bottom:18px;font-size:34px;}
        .mgm-intro{margin-bottom:16px;color:#42515a;font-size:16px;line-height:1.55;}
        .mgm-result-count{color:#42515a;font-size:16px;margin-top:12px;margin-bottom:12px;font-weight:600;}
        .mgm-search{width:100%;padding:14px 16px;border:1px solid #e6e6e6;border-radius:10px;font-size:15px;background:#fff;color:#10273a;box-shadow:0 1px 0 rgba(16,24,32,0.02);}

        .mgm-btn, .mgm-btn-submit{background:{$accent};color:#fff;border:none;padding:10px 14px;border-radius:8px;font-weight:800;cursor:pointer;font-size:14px;transition:transform .2s ease, box-shadow .2s ease;}
        .mgm-btn:hover, .mgm-btn:focus, .mgm-btn-submit:hover, .mgm-btn-submit:focus{transform:translateY(-1px);box-shadow:0 10px 20px rgba(16,39,58,0.12);}
        .mgm-btn-small{background:transparent;border:1px solid {$accent};padding:8px 10px;border-radius:8px;cursor:pointer;color:{$accent};font-size:13px;transition:color .2s ease, background .2s ease;}
        .mgm-btn-small:hover, .mgm-btn-small:focus{background:rgba(32,178,170,0.08);}

        .mgm-cards{display:grid;gap:clamp(16px,2.6vw,22px);grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:stretch;}
        @media(max-width:480px){ .mgm-cards{grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;} }

        .mgm-card{background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e6ecef;display:flex;flex-direction:column;box-shadow:0 8px 20px rgba(16,24,32,0.06);transition:transform .2s ease, box-shadow .2s ease;color:#10273a;min-height:100%;}
        @media(hover:hover){
            .mgm-card:hover{transform:translateY(-2px);box-shadow:0 14px 32px rgba(16,39,58,0.14);}
        }
        @media (prefers-reduced-motion: reduce){
            .mgm-card,
            .mgm-btn,
            .mgm-btn-submit,
            .mgm-btn-small,
            .mgm-success-panel,
            .mgm-success-panel-icon,
            .mgm-success-overlay{transition:none !important;animation:none !important;}
        }
        .mgm-photo{height:200px;background:#f7fafb;display:flex;align-items:center;justify-content:center;overflow:hidden;}
        .mgm-photo img,
        .mgm-horizontal-doctor-photo img {
            width:100%;
            height:200px;
            object-fit:cover;
            object-position:50% 30%;
            display:block;
        }

        .mgm-horizontal-clinic-photo img,
        .mgm-clinic-logo-small img,
        .mgm-clinic-small-logo img {
            object-fit:cover;
            object-position:50% 50%;
        }

        .mgm-content{padding:12px;flex:1;display:flex;flex-direction:column;gap:8px;}
        .mgm-name{margin:0;font-size:18px;font-weight:800;color:#10273a;line-height:1.1;}
        /* SPECIALTY / CLINIC SUB: use black per request */
        .mgm-specialty{font-size:13px;color:#000;font-weight:700;margin-top:2px;}
        .mgm-clinic-sub{color:#000;font-size:13px;margin-top:6px;font-weight:700;}

        .mgm-desc{font-size:14px;color:#42515a;margin-top:6px;max-height:none;overflow:visible;}
        .mgm-desc.collapsed{max-height:4.6em;overflow:hidden;position:relative;line-height:1.15;}
        .mgm-desc.collapsed::after{ content:\"\"; position:absolute; left:0; right:0; bottom:0; height:2.2em; pointer-events:none; background:linear-gradient(transparent,#ffffff); }

        .mgm-readmore{
            background:transparent !important;
            border:none !important;
            padding:0 !important;
            margin-top:6px;
            display:inline-block;
            color:{$accent} !important;
            font-weight:700;
            font-size:13px;
            line-height:1;
            text-decoration:none;
            cursor:pointer;
            vertical-align:middle;
        }
        .mgm-readmore:hover,
        .mgm-readmore:focus { text-decoration:none; outline:none; }

        /* Horizontal scroll wrapper - hide native scrollbar visually but keep scroll behavior */
        .mgm-horizontal-scroll-wrapper{overflow-x:auto;display:flex;gap:12px;padding:12px;-webkit-overflow-scrolling:touch;scroll-snap-type:x mandatory;}
        /* hide scrollbar in modern browsers */
        .mgm-horizontal-scroll-wrapper { -ms-overflow-style: none; scrollbar-width: none; }
        .mgm-horizontal-scroll-wrapper::-webkit-scrollbar { height: 0; width: 0; display: none; }

        /* Horizontal clinic card: centered stacked layout (logo on top, name, website) */
        .mgm-horizontal-clinic-card, .mgm-horizontal-doctor-card{flex:0 0 auto;background:#fff;border-radius:10px;border:1px solid #eef2f2;display:flex;flex-direction:column;box-shadow:0 8px 18px rgba(16,24,32,0.06);scroll-snap-align:start;box-sizing:border-box;padding:12px;min-height:220px;align-items:center;text-align:center;}
        .mgm-horizontal-clinic-card { justify-content:flex-start; width:260px; }

        /* small centered square logo on top */
        .mgm-horizontal-clinic-card .mgm-horizontal-clinic-logo, 
        .mgm-horizontal-clinic-card .mgm-horizontal-clinic-logo img { width:64px; height:64px; border-radius:8px; object-fit:cover; display:block; margin:6px auto 10px; background:#f4f6f9; }

        .mgm-horizontal-clinic-name{font-weight:700;font-size:15px;margin:0;color:#000 !important;line-height:1.1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;width:100%;}

        /* website host: black, truncated if too long */
        .mgm-horizontal-clinic-website{margin-top:6px;display:block;width:100%;}
        .mgm-horizontal-clinic-website a{color:#000 !important;font-weight:600;text-decoration:none;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px;opacity:0.95;}

        /* push the actions area to the bottom for consistent card layout */
        .mgm-horizontal-clinic-actions { margin-top:auto; width:100%; display:flex; justify-content:center; }

        .mgm-horizontal-clinic-photo{height:140px;overflow:hidden;display:flex;align-items:center;justify-content:center;}
        .mgm-horizontal-clinic-photo img{width:100%;height:140px;object-fit:cover;}

        .mgm-horizontal-clinic-content{padding:10px;display:flex;flex-direction:column;gap:8px;flex:1;}
        .mgm-horizontal-clinic-name{font-weight:700;font-size:15px;margin:0;color:{$accent} !important;}

        .mgm-clinic-doctors-panel{display:none;padding:12px;border-top:1px solid #f1f1f1;background:#fafafa;border-radius:0 0 10px 10px;margin-top:8px;}
        .mgm-clinic-doctors-panel.is-open{display:block;}

        .mgm-meta-row{display:flex;gap:12px;align-items:center;font-size:13px;}
        .mgm-meta-link{display:flex;align-items:center;gap:8px;color:inherit;text-decoration:none;min-width:0;}
        .mgm-icon{width:18px;height:18px;flex:0 0 18px;display:inline-block;fill:{$accent} !important;color:{$accent} !important;}
        .mgm-meta-text{display:inline-block;color:#000;font-weight:600;}

        .mgm-clinic-logo-small{width:72px;height:72px;border-radius:8px;overflow:hidden;flex:0 0 72px;background:#f4f6f9;display:flex;align-items:center;justify-content:center;}
        .mgm-clinic-logo-small img{width:72px;height:72px;object-fit:cover;border-radius:8px;}
        .mgm-clinic-link{color:#000 !important;font-weight:600;text-decoration:none;}

        .mgm-clinic-small-logo{width:72px;height:72px;border-radius:8px;overflow:hidden;flex:0 0 72px;background:#f4f6f9;display:flex;align-items:center;justify-content:center;margin-right:10px;}
        .mgm-clinic-small-logo img{width:72px;height:72px;object-fit:cover;border-radius:8px;display:block;}

        .mgm-scroll-widget .mgm-horizontal-clinic-card { flex: 0 0 auto; }

        .mgm-meta-website{margin-top:6px;display:block;}
        @media(max-width:599px){
            .mgm-meta-row{flex-direction:column;align-items:flex-start;gap:8px;}
            .mgm-meta-row .mgm-meta-link{width:100%;}
            .mgm-meta-row .mgm-meta-text{display:block;}
            .mgm-meta-website a{display:block;}
        }

        .mgm-horizontal-clinic-content{padding-bottom:12px;}
        .mgm-spec-option { display:inline-flex; align-items:center; gap:6px; margin-right:8px; margin-bottom:6px; cursor:pointer; }
        .mgm-spec-option input[type=\"checkbox\"]{ margin-right:6px; }

        .mgm-clinic-list{display:flex;flex-direction:column;gap:8px;}
        .mgm-clinic-line{display:flex;align-items:center;gap:12px;padding:12px;border:1px solid #eef2f2;border-radius:8px;background:#fff;}
        .mgm-clinic-line .mgm-clinic-left{display:flex;align-items:center;gap:12px;flex:1;min-width:0;}
        .mgm-clinic-line .mgm-clinic-info{flex:1;min-width:0;}
        .mgm-clinic-line .mgm-clinic-title{margin:0;font-weight:800;color:{$accent};font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .mgm-clinic-line .mgm-clinic-sub{color:#000;font-size:13px;margin-top:4px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}

        /* Feature showcase carousel */
        .mgm-clinic-showcase{max-width:1180px;margin:36px auto 48px;}
        .mgm-showcase-heading{margin:0 0 12px 12px;font-weight:800;color:#10273a;font-size:32px;}
        .mgm-showcase-track{overflow-x:auto;display:flex;gap:18px;padding:12px 12px 24px;-webkit-overflow-scrolling:touch;scroll-snap-type:x mandatory;}
        .mgm-showcase-track::-webkit-scrollbar{display:none;height:0;width:0;}
        .mgm-showcase-card{position:relative;flex:0 0 min(420px,80vw);min-height:360px;border-radius:24px;overflow:hidden;box-shadow:0 30px 60px rgba(16,39,58,0.25);display:flex;align-items:flex-end;background:#0f1824;color:#fff;background-size:cover;background-position:center;scroll-snap-align:center;}
        .mgm-showcase-card::before{content:\"\";position:absolute;inset:0;background:linear-gradient(180deg,rgba(7,17,27,0.15) 0%,rgba(7,17,27,0.75) 85%);}
        .mgm-showcase-glass{position:relative;z-index:1;width:100%;padding:28px;display:flex;flex-direction:column;gap:12px;background:rgba(255,255,255,0.2);backdrop-filter:blur(18px);border-radius:20px 20px 0 0;border:1px solid rgba(255,255,255,0.28);box-shadow:0 12px 28px rgba(15,31,45,0.18);}
        .mgm-showcase-tag{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(16,39,58,0.7);color:#fff;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;width:-moz-fit-content;width:fit-content;}
        .mgm-showcase-title{margin:0;font-size:28px;font-weight:800;color:#fff;line-height:1.15;}
        .mgm-showcase-specs{margin:0;color:rgba(255,255,255,0.88);font-weight:600;font-size:15px;}
        .mgm-showcase-location{margin:0;color:rgba(255,255,255,0.8);font-size:14px;}
        .mgm-showcase-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;}
        .mgm-showcase-button{display:inline-flex;align-items:center;gap:6px;background:{$accent};color:#0a2131;padding:12px 20px;border-radius:999px;font-weight:800;text-decoration:none;box-shadow:0 12px 24px rgba(32,178,170,0.28);transition:transform .2s ease, box-shadow .2s ease;}
        .mgm-showcase-button:hover{text-decoration:none;transform:translateY(-2px);box-shadow:0 18px 28px rgba(32,178,170,0.35);}
        .mgm-showcase-button.secondary{background:rgba(255,255,255,0.18);color:#fff;border:1px solid rgba(255,255,255,0.38);box-shadow:none;}

        .mgm-apply-toast{position:fixed;right:24px;bottom:24px;z-index:99998;max-width:320px;pointer-events:none;opacity:0;transform:translateY(20px);transition:opacity .28s ease, transform .28s ease;}
        .mgm-apply-toast.is-visible{opacity:1;transform:translateY(0);}
        .mgm-apply-toast-card{background:rgba(16,39,58,0.88);color:#fff;padding:18px 20px;border-radius:18px;box-shadow:0 24px 48px rgba(16,39,58,0.28);backdrop-filter:blur(18px);display:flex;gap:12px;align-items:flex-start;pointer-events:auto;position:relative;overflow:hidden;}
        .mgm-apply-toast-message{flex:1;min-width:0;}
        .mgm-apply-toast-card strong{display:block;font-size:16px;margin-bottom:4px;}
        .mgm-apply-toast-card p{margin:0;font-size:14px;line-height:1.45;}
        .mgm-apply-toast-close{position:absolute;top:10px;right:12px;background:transparent;border:none;color:#fff;font-size:18px;line-height:1;cursor:pointer;}
        @media(max-width:768px){
            .mgm-showcase-card{flex:0 0 calc(100vw - 48px);}
            .mgm-showcase-glass{padding:24px;}
            .mgm-showcase-title{font-size:24px;}
        }
        @media(max-width:599px){
            .mgm-showcase-card{flex:0 0 calc(100vw - 32px);min-height:320px;}
            .mgm-showcase-glass{padding:22px;}
            .mgm-showcase-button{width:100%;justify-content:center;}
            .mgm-apply-toast{left:12px;right:12px;bottom:18px;}
        }
        @media(max-width:599px){
            .mgm-clinic-line{flex-direction:column;align-items:flex-start;}
            .mgm-clinic-line .mgm-clinic-left{width:100%;}
            .mgm-desc.collapsed{max-height:4.6em;}
        }

        @media(max-width:480px){
            .mgm-wrap { padding:18px 12px 56px; margin:0 auto 28px; }
            .mgm-heading { font-size:24px; }
            .mgm-photo img, .mgm-horizontal-doctor-photo img { height:160px; object-position:50% 35%; }
            .mgm-clinic-logo-small, .mgm-clinic-small-logo { width:64px; height:64px; }
            .mgm-horizontal-clinic-card, .mgm-horizontal-doctor-card { width:220px; min-height:200px; }
        }

        .mgm-doctor-line .mgm-doctor-photo-wrapper { position: relative; display:inline-block; }
        .mgm-doctor-line .mgm-clinic-badge { position: absolute; right: -8px; bottom: -8px; width:48px; height:48px; border-radius:8px; overflow:hidden; border:2px solid #fff; box-shadow:0 4px 10px rgba(16,24,32,0.08); background:#fff; }
        .mgm-doctor-line .mgm-doctor-photo { width:100px; height:100px; object-fit:cover; border-radius:8px; display:block; }
        @media(max-width:599px){ .mgm-doctor-line .mgm-doctor-photo { width:84px; height:84px; } .mgm-doctor-line .mgm-clinic-badge { width:40px; height:40px; } }

        @media (max-width: 599px) {
            .mgm-card,
            .mgm-clinic-line,
            .mgm-doctor-line,
            .mgm-horizontal-clinic-card,
            .mgm-horizontal-doctor-card,
            .mgm-horizontal-clinic-content,
            .mgm-content {
                flex-direction: column !important;
                align-items: stretch !important;
                width: 100% !important;
                min-width: 0 !important;
            }

            .mgm-photo img,
            .mgm-horizontal-doctor-photo img,
            .mgm-horizontal-clinic-photo img,
            .mgm-clinic-logo-small img,
            .mgm-clinic-small-logo img {
                width: 100% !important;
                height: auto !important;
                object-fit: cover;
                display: block;
            }

            .mgm-name,
            .mgm-clinic-title,
            .mgm-horizontal-clinic-name,
            .mgm-specialty,
            .mgm-desc,
            .mgm-clinic-sub {
                text-align: left !important;
                white-space: normal !important;
                overflow-wrap: anywhere !important;
                word-break: break-word !important;
                hyphens: auto !important;
            }

            .mgm-search,
            .mgm-select {
                width: 100% !important;
                box-sizing: border-box;
            }

            .mgm-btn,
            .mgm-btn-small {
                display: inline-flex;
                justify-content: center;
                align-items: center;
                white-space: normal;
                word-break: break-word;
            }

            .mgm-wrap {
                padding-left: 12px !important;
                padding-right: 12px !important;
            }

            .mgm-desc.collapsed {
                max-height: 5.2em;
            }
        }

        .mgm-doctor-list{display:flex;flex-direction:column;gap:0;background:transparent;}
        .mgm-doctor-line{display:flex;align-items:center;gap:16px;padding:18px;border-bottom:1px solid #eef2f2;background:#fff;border-radius:0;position:relative;}
        .mgm-doctor-line .mgm-doctor-photo { width:84px;height:84px;border-radius:8px;flex:0 0 84px;overflow:hidden;background:#f4f6f9;display:flex;align-items:center;justify-content:center;}
        .mgm-doctor-line .mgm-doctor-content{flex:1;min-width:0;}
        .mgm-doctor-line .mgm-name{font-size:20px;color:#10273a;margin-bottom:4px;}
        .mgm-doctor-line .mgm-spec{color:#000;font-size:15px;margin-bottom:2px;}

        .mgm-cta-panel{display:flex;justify-content:space-between;align-items:center;padding:18px;border-radius:8px;background:#f6faf9;margin-top:18px;border:1px solid #eef6f4;}
        .mgm-cta-panel .mgm-cta-text{font-size:16px;color:#10273a;font-weight:700;}
        .mgm-cta-panel .mgm-cta-actions{display:flex;gap:12px;align-items:center;}
        .mgm-cta-panel .mgm-cta-button{background:{$accent};color:#fff;padding:10px 14px;border-radius:8px;font-weight:800;text-decoration:none;}
        @media(max-width:599px){ .mgm-cta-panel{flex-direction:column;align-items:stretch;gap:12px;} }

        /* Info popup button + overlay */
        .mgm-info-btn { background:transparent;border:1px solid #e6e6e6;padding:8px;border-radius:8px;color:{$accent};cursor:pointer;font-weight:700; }
        .mgm-info-btn:focus { outline:2px solid rgba(32,178,170,0.18); }

        /* small circular info button used on the List view */
        .mgm-info-circle { width:32px;height:32px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;padding:0;border:1px solid #e6e6e6;background:#fff;color:{$accent};cursor:pointer;line-height:1; }
        .mgm-info-circle:hover, .mgm-info-circle:focus { background: rgba(32,178,170,0.06); outline: none; }

        .mgm-info-popup-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.35); display:flex; align-items:center; justify-content:center; z-index:99999; padding:20px; }
        .mgm-info-popup-card { background:#fff; border-radius:10px; max-width:420px; width:100%; box-shadow:0 20px 40px rgba(16,24,32,0.3); padding:16px; display:flex; gap:12px; align-items:flex-start; position:relative; }
        .mgm-info-popup-card .mgm-popup-logo { width:72px; height:72px; border-radius:8px; overflow:hidden; background:#f4f6f9; flex:0 0 72px; display:flex; align-items:center; justify-content:center; }
        .mgm-info-popup-card .mgm-popup-body { flex:1; min-width:0; }
        .mgm-info-popup-card .mgm-popup-title { font-weight:800; color:#10273a; margin:0 0 6px; font-size:18px; }
        .mgm-info-popup-card .mgm-popup-specs { color:#000; font-weight:700; font-size:13px; margin-bottom:8px; display:block; }
        .mgm-info-popup-card .mgm-popup-website { font-weight:600; color:#000; text-decoration:none; display:inline-block; margin-top:6px; }
        .mgm-info-popup-close { position:absolute; right:16px; top:12px; background:transparent;border:none;font-size:20px;color:#9aa4b2; cursor:pointer; }

        @media(max-width:599px){
            .mgm-info-popup-card { max-width:100%; flex-direction:column; align-items:stretch; padding:14px; }
            .mgm-info-popup-card .mgm-popup-logo { width:72px; height:72px; margin:0 auto; }
            .mgm-info-popup-card .mgm-popup-body { text-align:center; }
            .mgm-info-popup-close { right:10px; top:6px; }
        }
        ";
    }

    private function core_js() {
        return <<<'JS'
(function(){
    document.addEventListener('DOMContentLoaded', function(){

        function createEvt(name) {
            try { return new Event(name); } catch (e) { var evt = document.createEvent('Event'); evt.initEvent(name, true, true); return evt; }
        }

        function setupDirectory(container) {
            if (!container) return;

            var search = container.querySelector('.mgm-search');
            var spec = container.querySelector('.mgm-specialty-select');
            var clinic = container.querySelector('.mgm-clinic-select');
            var cards = container.querySelectorAll('.mgm-card');
            var doctorLines = container.querySelectorAll('.mgm-doctor-line');
            var clinicCards = container.querySelectorAll('.mgm-clinic-card');

            function filterCards(cardList){
                if (!cardList) return;
                var visibleCount = 0;
                cardList.forEach(function(card){
                    var q = search ? (search.value || '').trim().toLowerCase() : '';
                    var s = spec ? (spec.value || 'all') : 'all';
                    var c = clinic ? (clinic.value || 'all') : 'all';
                    var text = (card.getAttribute('data-searchtext') || card.textContent || '').toLowerCase();
                    var specs = (card.getAttribute('data-specialties') || '').split(',').filter(Boolean);
                    var clinics = (card.getAttribute('data-clinics') || '').split(',').filter(Boolean);
                    var specMatch = (!s || s === 'all') || specs.indexOf(String(s)) !== -1;
                    var clinicMatch = (!c || c === 'all') || clinics.indexOf(String(c)) !== -1;
                    var textMatch = (!q) || (text.indexOf(q) !== -1);
                    var isVisible = (specMatch && clinicMatch && textMatch);
                    card.style.display = isVisible ? '' : 'none';
                    if (isVisible) visibleCount++;
                });

                var countEl = container.querySelector('.mgm-result-count');
                if (countEl) {
                    var totalCount = cardList.length;
                    var itemType = container.querySelector('.mgm-doctor-line') ? 'doctor' : (container.querySelector('.mgm-clinic-card') ? 'clinic' : 'item');
                    var itemTypePlural = itemType + (visibleCount !== 1 ? 's' : '');
                    countEl.textContent = 'Showing ' + visibleCount + ' of ' + totalCount + ' ' + itemTypePlural;
                }
            }

            if (cards.length) {
                if (search) search.addEventListener('input', function(){ filterCards(cards); });
                if (spec) spec.addEventListener('change', function(){ filterCards(cards); });
                if (clinic) clinic.addEventListener('change', function(){ filterCards(cards); });
                filterCards(cards);
            }

            if (doctorLines.length) {
                if (search) search.addEventListener('input', function(){ filterCards(doctorLines); });
                if (spec) spec.addEventListener('change', function(){ filterCards(doctorLines); });
                if (clinic) clinic.addEventListener('change', function(){ filterCards(doctorLines); });
                filterCards(doctorLines);
            }

            if (clinicCards.length) {
                var clinicSearch = container.querySelector('.mgm-clinic-search');
                var clinicSpec = container.querySelector('.mgm-clinic-specialty');
                function filterClinics(){
                    var q = clinicSearch ? (clinicSearch.value || '').trim().toLowerCase() : '';
                    var s = clinicSpec ? (clinicSpec.value || 'all') : 'all';
                    clinicCards.forEach(function(card){
                        var text = (card.getAttribute('data-searchtext') || card.textContent || '').toLowerCase();
                        var specs = (card.getAttribute('data-specialties') || '').split(',').filter(Boolean);
                        var specMatch = (!s || s === 'all') || specs.indexOf(String(s)) !== -1;
                        var textMatch = (!q) || (text.indexOf(q) !== -1);
                        card.style.display = (specMatch && textMatch) ? '' : 'none';
                    });
                }
                if (clinicSearch) clinicSearch.addEventListener('input', filterClinics);
                if (clinicSpec) clinicSpec.addEventListener('change', filterClinics);
                filterClinics();
            }

            container.addEventListener('click', function(e){
                var btn = e.target.closest('[data-clinic-toggle]');
                if (!btn) return;
                e.preventDefault();
                var card = btn.closest('.mgm-horizontal-clinic-card');
                if (!card) return;
                var panel = card.querySelector('.mgm-clinic-doctors-panel');
                if (!panel) return;
                var open = panel.classList.toggle('is-open');
                panel.setAttribute('aria-hidden', open ? 'false' : 'true');
            });

            // Enhanced: Auto-scroll + drag support (pointer-friendly)
            container.querySelectorAll('.mgm-horizontal-scroll-wrapper').forEach(function(wrapper){
                // Drag-to-scroll (pointer unified), pause/resume handling, and auto-scroll via rAF
                var isDown = false;
                var startX = 0;
                var startScroll = 0;

                // Auto-scroll configuration (data-auto="1" to enable)
                var enabled = (wrapper.getAttribute('data-auto') === '1' || wrapper.dataset.auto === '1');
                var pixelsPerSecond = parseFloat(wrapper.getAttribute('data-auto-speed') || wrapper.dataset.autoSpeed) || 42;
                var direction = 1; // 1 = forward, -1 = backward (ping-pong)
                var rafId = null;
                var lastTs = null;

                // Interaction / pause management
                var userInteracting = false;
                var resumeTimer = null;
                function clearResumeTimer(){ if (resumeTimer) { clearTimeout(resumeTimer); resumeTimer = null; } }
                function pauseThenResume(ms){
                    userInteracting = true;
                    clearResumeTimer();
                    resumeTimer = setTimeout(function(){ userInteracting = false; }, typeof ms === 'number' ? ms : 2200);
                }

                function pointerStart(clientX, pointerId){
                    isDown = true;
                    startX = clientX - wrapper.getBoundingClientRect().left;
                    startScroll = wrapper.scrollLeft;
                    wrapper.classList.add('dragging');
                    userInteracting = true;
                    clearResumeTimer();
                    try { if (pointerId && wrapper.setPointerCapture) wrapper.setPointerCapture(pointerId); } catch (err) {}
                }
                function pointerMove(clientX){
                    if (!isDown) return;
                    var x = clientX - wrapper.getBoundingClientRect().left;
                    var walk = (x - startX) * 1;
                    wrapper.scrollLeft = startScroll - walk;
                }
                function pointerEnd(pointerId){
                    if (!isDown) return;
                    isDown = false;
                    wrapper.classList.remove('dragging');
                    pauseThenResume(2200);
                    try { if (pointerId && wrapper.releasePointerCapture) wrapper.releasePointerCapture(pointerId); } catch (err) {}
                }

                // Pointer events (covers mouse + touch where supported)
                wrapper.addEventListener('pointerdown', function(e){
                    if (e.button && e.button !== 0) return;
                    pointerStart(e.clientX, e.pointerId);
                }, { passive: true });

                wrapper.addEventListener('pointermove', function(e){
                    pointerMove(e.clientX);
                }, { passive: false });

                wrapper.addEventListener('pointerup', function(e){
                    pointerEnd(e.pointerId);
                }, { passive: true });
                wrapper.addEventListener('pointercancel', function(e){
                    pointerEnd(e.pointerId);
                }, { passive: true });

                // For environments without pointer events, fallback to touch/mouse
                // mouse
                wrapper.addEventListener('mousedown', function(e){
                    if (e.button !== 0) return;
                    pointerStart(e.pageX);
                }, { passive: true });
                document.addEventListener('mousemove', function(e){
                    pointerMove(e.pageX);
                }, { passive: false });
                document.addEventListener('mouseup', function(){
                    pointerEnd();
                }, { passive: true });

                // touch (ensure preventing default during move when dragging)
                wrapper.addEventListener('touchstart', function(e){
                    if (!e.touches || !e.touches[0]) return;
                    pointerStart(e.touches[0].clientX);
                }, { passive: true });
                wrapper.addEventListener('touchmove', function(e){
                    if (!e.touches || !e.touches[0]) return;
                    // allow page to scroll if not dragging
                    if (isDown) {
                        e.preventDefault && e.preventDefault();
                    }
                }
            }
        }

        $this->clinic_apply_link_cache = $apply_page ? esc_url( get_permalink( $apply_page ) ) : esc_url( home_url( '/' ) );

        return $this->clinic_apply_link_cache;
    }

    public function shortcode_clinic_apply() {
        $msg = '';
        $success = false;
        $overlay_markup = '';
        $tutorial_html = '';

        $custom_fields = $this->get_setting( 'clinic_apply_form_fields' );
        if ( ! is_array( $custom_fields ) ) {
            $custom_fields = [];
        } else {
            $custom_fields = array_values( $custom_fields );
        }

        $core_fields = $this->get_clinic_apply_core_fields();
        $core_defaults = $this->get_clinic_apply_core_field_defaults();
        $name_config        = isset( $core_fields['name'] ) ? $core_fields['name'] : $core_defaults['name'];
        $phone_config       = isset( $core_fields['phone'] ) ? $core_fields['phone'] : $core_defaults['phone'];
        $website_config     = isset( $core_fields['website'] ) ? $core_fields['website'] : $core_defaults['website'];
        $specialties_config = isset( $core_fields['specialties'] ) ? $core_fields['specialties'] : $core_defaults['specialties'];
        $locations_config   = isset( $core_fields['locations'] ) ? $core_fields['locations'] : $core_defaults['locations'];
        $short_config       = isset( $core_fields['short'] ) ? $core_fields['short'] : $core_defaults['short'];
        $logo_config        = isset( $core_fields['logo'] ) ? $core_fields['logo'] : $core_defaults['logo'];
        $doctors_config     = isset( $core_fields['doctors'] ) ? $core_fields['doctors'] : $core_defaults['doctors'];

        $sticky = [
            'name'                 => '',
            'phone'                => '',
            'website'              => '',
            'short'                => '',
            'locations'            => [],
            'selected_specialties' => [],
            'new_parents'          => [],
            'other_specialties'    => [],
            'custom'               => [],
        ];

        $errors            = [];
        $warnings          = [];
        $custom_submission = [];
        $is_first_time_provider = false;
        $dismiss_key       = '';
        $search_identifier = '';

        if ( isset( $_POST['mgm_clinic_apply_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgm_clinic_apply_nonce'] ) ), self::NONCE_CLINIC_APPLY_ACTION ) ) {
            $name    = '';
            if ( ! empty( $name_config['enabled'] ) ) {
                $name = sanitize_text_field( wp_unslash( $_POST['mgm_clinic_name'] ?? '' ) );
            }

            $phone = '';
            if ( ! empty( $phone_config['enabled'] ) ) {
                $phone = sanitize_text_field( wp_unslash( $_POST['mgm_phone'] ?? '' ) );
            }

            $website = '';
            if ( ! empty( $website_config['enabled'] ) ) {
                $website = esc_url_raw( wp_unslash( $_POST['mgm_website'] ?? '' ) );
            }

            $short = '';
            if ( ! empty( $short_config['enabled'] ) ) {
                $short = sanitize_textarea_field( wp_unslash( $_POST['mgm_short_description'] ?? '' ) );
            }

            $sticky['name']    = $name;
            $sticky['phone']   = $phone;
            $sticky['website'] = $website;
            $sticky['short']   = $short;

            $locations = [];
            if ( ! empty( $locations_config['enabled'] ) ) {
                if ( ! empty( $_POST['mgm_locations'] ) && is_array( $_POST['mgm_locations'] ) ) {
                    foreach ( $_POST['mgm_locations'] as $loc ) {
                        $loc = sanitize_text_field( wp_unslash( $loc ) );
                        if ( '' !== $loc ) {
                            $locations[] = $loc;
                        }
                    }
                }
            }
            $sticky['locations'] = $locations;

            $special_terms_to_set = [];
            $clinic_added_term_ids = [];
            $selected_specialties = [];

            $new_parent_values = [];
            $other_specialty_values = [];

            if ( ! empty( $specialties_config['enabled'] ) ) {
                if ( ! empty( $_POST['mgm_specialties'] ) && is_array( $_POST['mgm_specialties'] ) ) {
                    foreach ( $_POST['mgm_specialties'] as $s ) {
                        if ( is_numeric( $s ) ) {
                            $id = intval( $s );
                            if ( $id > 0 ) {
                                $special_terms_to_set[] = $id;
                                $selected_specialties[] = $id;
                            }
                        }
                    }
                }

                if ( ! empty( $_POST['mgm_specialty_new_parents'] ) && is_array( $_POST['mgm_specialty_new_parents'] ) ) {
                    foreach ( $_POST['mgm_specialty_new_parents'] as $parent_name_raw ) {
                        $parent_name = sanitize_text_field( wp_unslash( $parent_name_raw ) );
                        if ( '' === $parent_name ) {
                            continue;
                        }
                        $new_parent_values[] = $parent_name;
                        $exist = term_exists( $parent_name, $this->taxonomy );
                        if ( $exist ) {
                            $parent_id = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                        } else {
                            $created   = wp_insert_term( $parent_name, $this->taxonomy );
                            $parent_id = ! is_wp_error( $created ) && isset( $created['term_id'] ) ? intval( $created['term_id'] ) : 0;
                        }
                        if ( $parent_id ) {
                            $special_terms_to_set[] = $parent_id;
                            $clinic_added_term_ids[] = $parent_id;
                        }
                    }
                }

                if ( ! empty( $_POST['mgm_specialty_others'] ) && is_array( $_POST['mgm_specialty_others'] ) ) {
                    foreach ( $_POST['mgm_specialty_others'] as $oth ) {
                        $oth = sanitize_text_field( wp_unslash( $oth ) );
                        if ( '' === $oth ) {
                            continue;
                        }
                        $other_specialty_values[] = $oth;
                        $exist = term_exists( $oth, $this->taxonomy );
                        if ( $exist ) {
                            $special_terms_to_set[] = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                        } else {
                            $created = wp_insert_term( $oth, $this->taxonomy );
                            if ( ! is_wp_error( $created ) && isset( $created['term_id'] ) ) {
                                $special_terms_to_set[] = intval( $created['term_id'] );
                            }
                        }
                    }
                }

                $special_terms_to_set = array_values( array_unique( array_map( 'intval', $special_terms_to_set ) ) );
                if ( count( $special_terms_to_set ) > self::MAX_SPECIALTIES_PER_CLINIC ) {
                    $special_terms_to_set = array_slice( $special_terms_to_set, 0, self::MAX_SPECIALTIES_PER_CLINIC );
                    $warnings[] = sprintf(
                        esc_html__( 'You selected more than %d specialties. Only the first %d were saved for this clinic. Please edit the clinic in the dashboard to refine the list.', 'mgm-manager-enhanced' ),
                        self::MAX_SPECIALTIES_PER_CLINIC,
                        self::MAX_SPECIALTIES_PER_CLINIC
                    );
                }
            }

            $sticky['selected_specialties'] = $selected_specialties;
            $sticky['new_parents']          = $new_parent_values;
            $sticky['other_specialties']    = $other_specialty_values;

            if ( ! empty( $name_config['enabled'] ) && ! empty( $name_config['required'] ) && '' === $name ) {
                $label = ! empty( $name_config['label'] ) ? $name_config['label'] : __( 'Clinic name', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $phone_config['enabled'] ) && ! empty( $phone_config['required'] ) && '' === $phone ) {
                $label = ! empty( $phone_config['label'] ) ? $phone_config['label'] : __( 'Phone', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $website_config['enabled'] ) && ! empty( $website_config['required'] ) ) {
                if ( '' === $website ) {
                    $label = ! empty( $website_config['label'] ) ? $website_config['label'] : __( 'Website', 'mgm-manager-enhanced' );
                    $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
                    pointerMove(e.touches[0].clientX);
                }, { passive: false });
                wrapper.addEventListener('touchend', function(){
                    pointerEnd();
                }, { passive: true });

                // Other interactions that should pause auto-scroll
                wrapper.addEventListener('wheel', function(){ pauseThenResume(); }, { passive: true });
                wrapper.addEventListener('mouseenter', function(){ pauseThenResume(); });
                wrapper.addEventListener('focusin', function(){ pauseThenResume(); });
                wrapper.addEventListener('focusout', function(){ pauseThenResume(); });

                // requestAnimationFrame tick
                function tick(ts){
                    if (!lastTs) lastTs = ts;
                    var dt = ts - lastTs;
                    lastTs = ts;

                    if (enabled && !userInteracting) {
                        var max = wrapper.scrollWidth - wrapper.clientWidth;
                        if (max > 0) {
                            var delta = direction * (pixelsPerSecond * (dt / 1000));
                            wrapper.scrollLeft = Math.max(0, Math.min(max, wrapper.scrollLeft + delta));

                            // ping-pong at edges
                            if (wrapper.scrollLeft <= 0 + 0.5) { direction = 1; }
                            else if (wrapper.scrollLeft >= max - 0.5) { direction = -1; }
                        }
                    }
                    rafId = requestAnimationFrame(tick);
                }

            if ( ! empty( $short_config['enabled'] ) && ! empty( $short_config['required'] ) && '' === $short ) {
                $label = ! empty( $short_config['label'] ) ? $short_config['label'] : __( 'Short description', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $locations_config['enabled'] ) && ! empty( $locations_config['required'] ) ) {
                $filled_locations = array_filter( $locations );
                if ( empty( $filled_locations ) ) {
                    $heading = ! empty( $locations_config['heading'] ) ? $locations_config['heading'] : __( 'Locations', 'mgm-manager-enhanced' );
                    $errors[] = sprintf( __( 'Please add at least one entry to "%s".', 'mgm-manager-enhanced' ), $heading );
                if (enabled) {
                    rafId = requestAnimationFrame(tick);
                }

            if ( ! empty( $specialties_config['enabled'] ) && ! empty( $specialties_config['required'] ) && empty( $special_terms_to_set ) ) {
                $heading = ! empty( $specialties_config['heading'] ) ? $specialties_config['heading'] : __( 'Specialties', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please choose an option for "%s".', 'mgm-manager-enhanced' ), $heading );
            }

            $logo_uploaded = isset( $_FILES['mgm_logo'] ) && ! empty( $_FILES['mgm_logo']['name'] );
            if ( ! empty( $logo_config['enabled'] ) && ! empty( $logo_config['required'] ) && ! $logo_uploaded ) {
                $label = ! empty( $logo_config['label'] ) ? wp_strip_all_tags( $logo_config['label'] ) : __( 'Logo upload', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please upload a file for "%s".', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $custom_fields ) ) {
                foreach ( $custom_fields as $field ) {
                    if ( empty( $field['key'] ) ) {
                        continue;
                    }
                    $field_key  = $field['key'];
                    $input_name = 'mgm_custom_' . $field_key;
                    $raw_value  = isset( $_POST[ $input_name ] ) ? wp_unslash( $_POST[ $input_name ] ) : '';
                    if ( is_array( $raw_value ) ) {
                        $raw_value = '';
                    }

                    $value = '';
                    $type  = isset( $field['type'] ) ? $field['type'] : 'text';
                    switch ( $type ) {
                        case 'email':
                            $value = sanitize_email( $raw_value );
                            break;
                        case 'url':
                            $value = esc_url_raw( $raw_value );
                            break;
                        case 'textarea':
                            $value = sanitize_textarea_field( $raw_value );
                            break;
                        case 'tel':
                        case 'text':
                        default:
                            $value = sanitize_text_field( $raw_value );
                            break;
                    }

                    if ( 'select' === $type ) {
                        $value   = sanitize_text_field( $raw_value );
                        $allowed = [];
                        if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                            $allowed = array_map( 'strval', $field['options'] );
                        }
                        if ( '' !== $value && ! in_array( $value, $allowed, true ) ) {
                            $value = '';
                        }
                    }

                    $label_text = ! empty( $field['label'] ) ? $field['label'] : ucfirst( str_replace( '_', ' ', $field_key ) );

                    if ( ! empty( $field['required'] ) && '' === $value ) {
                        $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label_text );
                    }

                    $custom_submission[ $field_key ] = $value;
                    $sticky['custom'][ $field_key ] = $value;
                }
            }

            if ( empty( $errors ) ) {
                $postarr = [
                    'post_title'  => wp_strip_all_tags( $name ),
                    'post_status' => 'draft',
                    'post_type'   => $this->clinic_cpt,
                ];
                $post_id = wp_insert_post( $postarr );
                if ( $post_id && ! is_wp_error( $post_id ) ) {
                    $success = true;
                    if ( ! empty( $locations_config['enabled'] ) ) {
                        update_post_meta( $post_id, '_mgm_locations', $locations );
                    } else {
                        delete_post_meta( $post_id, '_mgm_locations' );
                    }

                    if ( ! empty( $phone_config['enabled'] ) ) {
                        if ( '' !== $phone ) {
                            update_post_meta( $post_id, '_mgm_phone', sanitize_text_field( $phone ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_phone' );
                        }
                    }

                    if ( ! empty( $website_config['enabled'] ) ) {
                        if ( '' !== $website ) {
                            update_post_meta( $post_id, '_mgm_website', esc_url_raw( $website ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_website' );
                        }
                    }

                    if ( ! empty( $short_config['enabled'] ) ) {
                        if ( '' !== $short ) {
                            update_post_meta( $post_id, '_mgm_short_description', sanitize_textarea_field( $short ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_short_description' );
                        }
                    }
                    if ( ! empty( $custom_submission ) ) {
                        update_post_meta( $post_id, '_mgm_custom_apply_fields', $custom_submission );
                    }

                    if ( ! empty( $special_terms_to_set ) ) {
                        $final_terms = $this->enforce_clinic_specialty_limit( $special_terms_to_set );
                        wp_set_post_terms( $post_id, $final_terms, $this->taxonomy );
                // cleanup observer: if wrapper removed, cancel rAF
                if (typeof MutationObserver !== 'undefined') {
                    var mo = new MutationObserver(function(m){
                        m.forEach(function(rec){
                            rec.removedNodes && rec.removedNodes.forEach(function(n){
                                if (n === wrapper) {
                                    if (rafId) cancelAnimationFrame(rafId);
                                    mo.disconnect();
                                }
                            });
                        });
                    });
                    mo.observe(wrapper.parentNode || document.body, { childList: true });
                }
            });

            try {
                var params = new URLSearchParams(window.location.search);
                var clinicParam = params.get('clinic');
                var specialtyParam = params.get('specialty') || params.get('specialty_id');
                var qParam = params.get('q') || params.get('s');

                if (clinicParam && clinic) {
                    var hasOption = Array.prototype.slice.call(clinic.options).some(function(o){ return String(o.value) === String(clinicParam); });
                    clinic.value = hasOption ? String(clinicParam) : clinicParam;
                    clinic.dispatchEvent(createEvt('change'));
                }
                if (specialtyParam && spec) {
                    var hasSpec = Array.prototype.slice.call(spec.options).some(function(o){ return String(o.value) === String(specialtyParam); });
                    if (hasSpec) {
                        spec.value = String(specialtyParam);
                        spec.dispatchEvent(createEvt('change'));
                    }
                }
                if (qParam && search) {
                    search.value = qParam;
                    search.dispatchEvent(createEvt('input'));
                }
            } catch(e) { /* ignore */ }

                    if ( ! empty( $logo_config['enabled'] ) && $logo_uploaded ) {
                        $file = $_FILES['mgm_logo'];
                        $allowed_types = [ 'image/jpeg', 'image/jpg', 'image/png', 'image/webp' ];
                        if ( (int) $file['size'] <= 3 * 1024 * 1024 && in_array( $file['type'], $allowed_types, true ) ) {
                            if ( ! function_exists( 'wp_handle_upload' ) ) {
                                require_once ABSPATH . 'wp-admin/includes/file.php';
                                require_once ABSPATH . 'wp-admin/includes/image.php';
                                require_once ABSPATH . 'wp-admin/includes/media.php';
                            }
                            $upload = wp_handle_upload( $file, [ 'test_form' => false ] );
                            if ( isset( $upload['file'] ) ) {
                                $filetype = wp_check_filetype( $upload['file'] );
                                $attach   = [
                                    'post_mime_type' => $filetype['type'],
                                    'post_title'     => sanitize_file_name( basename( $upload['file'] ) ),
                                    'post_status'    => 'inherit',
                                ];
                                $aid = wp_insert_attachment( $attach, $upload['file'], $post_id );
                                if ( ! is_wp_error( $aid ) ) {
                                    $meta = wp_generate_attachment_metadata( $aid, $upload['file'] );
                                    wp_update_attachment_metadata( $aid, $meta );
                                    set_post_thumbnail( $post_id, $aid );
                                }
                            }
                        } else {
                            $success = false;
                            $errors[] = __( 'Invalid logo. Allowed JPG/PNG/WEBP and max 3MB.', 'mgm-manager-enhanced' );
                        }
                    }

                    $doctor_ids      = [];
                    $clinic_term_ids = array_values( array_unique( array_map( 'intval', $special_terms_to_set ) ) );
                    $clinic_term_ids = $this->enforce_clinic_specialty_limit( $clinic_term_ids );

                    if ( ! empty( $doctors_config['enabled'] ) && ! empty( $_POST['mgm_doctor_name'] ) && is_array( $_POST['mgm_doctor_name'] ) ) {
                        $names  = $_POST['mgm_doctor_name'];
                        $emails = $_POST['mgm_doctor_email'] ?? [];
                        $phones = $_POST['mgm_doctor_phone'] ?? [];
                        $descs  = $_POST['mgm_doctor_description'] ?? [];

                        foreach ( $names as $i => $dname_raw ) {
                            $dname  = sanitize_text_field( wp_unslash( $dname_raw ) );
                            $demail = isset( $emails[ $i ] ) ? sanitize_email( wp_unslash( $emails[ $i ] ) ) : '';
                            $dphone = isset( $phones[ $i ] ) ? sanitize_text_field( wp_unslash( $phones[ $i ] ) ) : '';
                            $ddesc  = isset( $descs[ $i ] ) ? sanitize_textarea_field( wp_unslash( $descs[ $i ] ) ) : '';

                            if ( '' === $dname && '' === $demail && '' === $dphone && '' === $ddesc ) {
                                continue;
                            }
            (function(){
                var maxLength = 240;
                function setup() {
                    container.querySelectorAll('.mgm-desc').forEach(function(el){
                        if (el.dataset.mgmReadProcessed) return;
                        var full = el.textContent || '';
                        if (full.length <= maxLength) return;
                        el.dataset.mgmReadProcessed = '1';
                        el.classList.add('collapsed');

                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'mgm-readmore';
                        btn.textContent = 'Read more';
                        btn.setAttribute('aria-expanded','false');

                        btn.addEventListener('click', function(){
                            var currentlyCollapsed = el.classList.toggle('collapsed');
                            if (currentlyCollapsed) {
                                btn.textContent = 'Read more';
                                btn.setAttribute('aria-expanded','false');
                            } else {
                                btn.textContent = 'Show less';
                                btn.setAttribute('aria-expanded','true');
                            }
                        });

                        el.parentNode.insertBefore(btn, el.nextSibling);
                    });
                }
                setup();
                var obs = new MutationObserver(function(){ setup(); });
                obs.observe(container, { childList: true, subtree: true });
            })();
        }

        document.querySelectorAll('.mgm-directory').forEach(function(c){
            setupDirectory(c);
        });

        (function(){
            var specialties = (window.mgmManager && Array.isArray(window.mgmManager.specialties)) ? window.mgmManager.specialties : [];

            function getClinicSelectedSpecialties() {
                var selected = [];
                // checked existing term IDs (parents and children)
                document.querySelectorAll('input[name="mgm_specialties[]"]:checked').forEach(function(cb){
                    var id = parseInt(cb.value, 10);
                    var found = specialties.find(function(s){ return s.id === id; });
                    if (found) selected.push({ id: found.id, name: found.name, is_term: true });
                });

                // legacy: free-text other specialties and new parent/child free-text inputs
                document.querySelectorAll('.mgm-clinic-other-specialties input[name="mgm_specialty_others[]"], .mgm-clinic-other-specialties input[type="text"]').forEach(function(inp){
                    var val = (inp.value || '').trim();
                    if ( val === '' ) return;
                    selected.push({ id: val, name: val, is_term: false });
                });

                                if ( $dphone ) {
                                    update_post_meta( $doc_id, '_mgm_phone', sanitize_text_field( $dphone ) );
                                }
                                if ( $demail ) {
                                    update_post_meta( $doc_id, '_mgm_email', $demail );
                                }
                                if ( $ddesc ) {
                                    update_post_meta( $doc_id, '_mgm_description', $ddesc );
                                }

                                if ( ! empty( $_FILES[ 'mgm_doctor_photo_' . $i ]['name'] ) ) {
                                    $doc_file = $_FILES[ 'mgm_doctor_photo_' . $i ];
                                    if ( $doc_file['size'] <= 3 * 1024 * 1024 && strpos( $doc_file['type'], 'image' ) !== false ) {
                                        if ( ! function_exists( 'wp_handle_upload' ) ) {
                                            require_once ABSPATH . 'wp-admin/includes/file.php';
                                            require_once ABSPATH . 'wp-admin/includes/image.php';
                                            require_once ABSPATH . 'wp-admin/includes/media.php';
                                        }
                                        $doc_upload = wp_handle_upload( $doc_file, [ 'test_form' => false ] );
                                        if ( isset( $doc_upload['file'] ) ) {
                                            $filetype = wp_check_filetype( $doc_upload['file'] );
                                            $attach   = [
                                                'post_mime_type' => $filetype['type'],
                                                'post_title'     => sanitize_file_name( basename( $doc_upload['file'] ) ),
                                                'post_status'    => 'inherit',
                                            ];
                                            $aid = wp_insert_attachment( $attach, $doc_upload['file'], $doc_id );
                                            if ( ! is_wp_error( $aid ) ) {
                                                $meta = wp_generate_attachment_metadata( $aid, $doc_upload['file'] );
                                                wp_update_attachment_metadata( $aid, $meta );
                                                set_post_thumbnail( $doc_id, $aid );
                                            }
                                        }
                                    }
                                }
                // dedupe by name (case-insensitive)
                var uniq = []; var seen = {};
                selected.forEach(function(s){
                    var key = String(s.name).toLowerCase();
                    if (!seen[key]) { seen[key]=true; uniq.push(s); }
                });
                return uniq;
            }

            function createSpecCheckboxesForDoctor(idx, allowedSpecs) {
                var container = document.createElement('div');
                container.style.display = 'flex';
                container.style.flexWrap = 'wrap';
                container.style.gap = '6px';

                allowedSpecs.forEach(function(s){
                    var label = document.createElement('label');
                    label.style.display = 'inline-flex';
                    label.style.alignItems = 'center';
                    label.style.gap = '6px';
                    label.style.padding = '6px 8px';
                    label.style.border = '1px solid #e9eef0';
                    label.style.borderRadius = '6px';

                    var input = document.createElement('input');
                    input.type = 'checkbox';
                    input.name = 'mgm_doctor_specialty[' + idx + '][]';
                    input.value = s.is_term ? String(s.id) : String(s.name);
                    var span = document.createElement('span');
                    span.textContent = s.name;

                    label.appendChild(input);
                    label.appendChild(span);
                    container.appendChild(label);
                });

                    if ( ! empty( $doctor_ids ) ) {
                        $existing = get_post_meta( $post_id, '_mgm_doctor_ids', true );
                        if ( ! is_array( $existing ) ) {
                            $existing = [];
                        }
                        $merged = array_values( array_unique( array_merge( $existing, $doctor_ids ) ) );
                        update_post_meta( $post_id, '_mgm_doctor_ids', $merged );
                    }

                    if ( ! empty( $clinic_added_term_ids ) ) {
                        $merged_terms       = array_values( array_unique( array_merge( $clinic_term_ids, $clinic_added_term_ids ) ) );
                        $final_clinic_terms = $this->enforce_clinic_specialty_limit( $merged_terms );
                        if ( count( $merged_terms ) > count( $final_clinic_terms ) ) {
                            $warnings[] = sprintf(
                                esc_html__( 'More than %d specialties were detected across the clinic and its doctors. Only the first %d specialties were saved for this clinic. Edit the clinic in the dashboard to adjust specialties.', 'mgm-manager-enhanced' ),
                                self::MAX_SPECIALTIES_PER_CLINIC,
                                self::MAX_SPECIALTIES_PER_CLINIC
                            );
                        }
                        wp_set_post_terms( $post_id, $final_clinic_terms, $this->taxonomy );
                    }

                    if ( $website ) {
                        $search_identifier = $website;
                        $existing_clinics = get_posts( [
                            'post_type'      => $this->clinic_cpt,
                            'post_status'    => 'any',
                            'meta_query'     => [
                                [
                                    'key'   => '_mgm_website',
                                    'value' => $website,
                                ],
                            ],
                            'posts_per_page' => 1,
                            'fields'         => 'ids',
                        ] );
                        if ( empty( $existing_clinics ) ) {
                            $is_first_time_provider = true;
                        }
                    } elseif ( $phone ) {
                        $search_identifier = $phone;
                        $existing_clinics = get_posts( [
                            'post_type'      => $this->clinic_cpt,
                            'post_status'    => 'any',
                            'meta_query'     => [
                                [
                                    'key'   => '_mgm_phone',
                                    'value' => $phone,
                                ],
                            ],
                            'posts_per_page' => 1,
                            'fields'         => 'ids',
                        ] );
                        if ( empty( $existing_clinics ) ) {
                            $is_first_time_provider = true;
                        }
                    } else {
                        $found_email = false;
                        if ( ! empty( $_POST['mgm_doctor_email'] ) && is_array( $_POST['mgm_doctor_email'] ) ) {
                            foreach ( $_POST['mgm_doctor_email'] as $em ) {
                                $em = sanitize_email( wp_unslash( $em ) );
                                if ( $em ) {
                                    $search_identifier = $em;
                                    $existing_docs     = get_posts( [
                                        'post_type'      => $this->doctor_cpt,
                                        'post_status'    => 'any',
                                        'meta_query'     => [
                                            [
                                                'key'   => '_mgm_email',
                                                'value' => $em,
                                            ],
                                        ],
                                        'posts_per_page' => 1,
                                        'fields'         => 'ids',
                                    ] );
                                    if ( empty( $existing_docs ) ) {
                                        $is_first_time_provider = true;
                                    }
                                    $found_email = true;
                                    break;
                                }
                            }
                        }
                        if ( ! $found_email ) {
                            $total_clinics   = wp_count_posts( $this->clinic_cpt );
                            $published_count = isset( $total_clinics->publish ) ? intval( $total_clinics->publish ) : 0;
                            if ( 0 === $published_count ) {
                                $is_first_time_provider = true;
                            }
                        }
                    }

                    wp_mail( get_option( 'admin_email' ), __( 'New Clinic Application', 'mgm-manager-enhanced' ), sprintf( __( 'A new clinic application was submitted: %s', 'mgm-manager-enhanced' ), $name ) );

                    if ( $success ) {
                        $success_text      = $this->get_setting( 'clinic_apply_success' );
                        $toast_text        = $this->get_setting( 'clinic_apply_toast' );
                        $overlay_heading   = $toast_text ? $toast_text : __( 'Application received!', 'mgm-manager-enhanced' );
                        $overlay_body      = $success_text;
                        $overlay_heading_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'mgm-apply-success-heading-' ) : uniqid( 'mgm-apply-success-heading-' );
                        $overlay_copy_id    = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'mgm-apply-success-copy-' ) : uniqid( 'mgm-apply-success-copy-' );

                        ob_start();
                        ?>
                        <div class="mgm-success-overlay" id="mgm-apply-success-overlay" role="dialog" aria-modal="true" aria-live="assertive" aria-hidden="true" aria-labelledby="<?php echo esc_attr( $overlay_heading_id ); ?>" aria-describedby="<?php echo esc_attr( $overlay_copy_id ); ?>" tabindex="-1">
                            <div class="mgm-success-panel">
                                <div class="mgm-success-panel-icon" aria-hidden="true">✔</div>
                                <h3 id="<?php echo esc_attr( $overlay_heading_id ); ?>"><?php echo esc_html( $overlay_heading ); ?></h3>
                                <div class="mgm-success-panel-copy" id="<?php echo esc_attr( $overlay_copy_id ); ?>"><?php echo wp_kses_post( wpautop( $overlay_body ) ); ?></div>
                                <div class="mgm-success-close"><button type="button" data-overlay-close="1"><?php esc_html_e( 'Close', 'mgm-manager-enhanced' ); ?></button></div>
                            </div>
                        </div>
                        <script>
                        (function(){
                            var overlay = document.getElementById('mgm-apply-success-overlay');
                            if(!overlay){return;}
                            var closeBtn = overlay.querySelector('[data-overlay-close]');
                            var previousActive = document.activeElement;
                            var timer = null;

                            function trapTabKey(event){
                                if(event.key !== 'Tab'){ return; }
                                var focusableSelectors = 'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
                                var focusables = overlay.querySelectorAll(focusableSelectors);
                                if(!focusables.length){
                                    event.preventDefault();
                                    overlay.focus();
                                    return;
                                }
                                var first = focusables[0];
                                var last = focusables[focusables.length - 1];
                                if(event.shiftKey){
                                    if(document.activeElement === first || document.activeElement === overlay){
                                        event.preventDefault();
                                        last.focus();
                                    }
                                } else if(document.activeElement === last){
                                    event.preventDefault();
                                    first.focus();
                                }
                            }

                            function restoreFocus(){
                                if(previousActive && typeof previousActive.focus === 'function'){
                                    previousActive.focus();
                                }
                            }

                            function hideOverlay(){
                                if(!overlay || overlay.classList.contains('is-hiding')){
                                    return;
                                }
                                if(timer){
                                    clearTimeout(timer);
                                    timer = null;
                                }
                                overlay.classList.add('is-hiding');
                                overlay.setAttribute('aria-hidden', 'true');
                                document.body.classList.remove('mgm-overlay-open');
                                document.removeEventListener('keydown', escHandler);
                                overlay.removeEventListener('keydown', trapTabKey);
                                setTimeout(function(){
                                    var overlayRef = overlay;
                                    overlay = null;
                                    if(overlayRef && overlayRef.parentNode){
                                        overlayRef.parentNode.removeChild(overlayRef);
                                    }
                                    restoreFocus();
                                }, 380);
                            }

                            function escHandler(e){
                                if(e.key === 'Escape'){
                                    e.preventDefault();
                                    hideOverlay();
                                }
                            }

                            document.body.classList.add('mgm-overlay-open');
                            overlay.setAttribute('aria-hidden', 'false');
                            overlay.addEventListener('keydown', trapTabKey);
                            document.addEventListener('keydown', escHandler);
                            requestAnimationFrame(function(){
                                overlay.classList.add('is-visible');
                                setTimeout(function(){
                                    if(closeBtn){
                                        closeBtn.focus();
                                    } else {
                                        overlay.focus();
                                    }
                                }, 60);
                            });
                            timer = setTimeout(hideOverlay, 5000);
                            if(closeBtn){
                                closeBtn.addEventListener('click', function(e){ e.preventDefault(); hideOverlay(); });
                            }
                            overlay.addEventListener('click', function(e){ if(e.target === overlay){ hideOverlay(); } });
                        })();
                        </script>
                        <?php
                        $overlay_markup = ob_get_clean();

                        $sticky = [
                            'name'                 => '',
                            'phone'                => '',
                            'website'              => '',
                            'short'                => '',
                            'locations'            => [],
                            'selected_specialties' => [],
                            'new_parents'          => [],
                            'other_specialties'    => [],
                            'custom'               => [],
                        ];
                    }

                    if ( $is_first_time_provider ) {
                        $dismiss_key = md5( $post_id . '|' . $search_identifier );
                        $tutorial_html = '
                        <div id="mgm-first-time-tutorial-overlay" style="display:none;position:fixed;inset:0;z-index:99998;background:rgba(0,0,0,0.45);align-items:center;justify-content:center;padding:20px;">
                            <div role="dialog" aria-modal="true" aria-labelledby="mgm-tut-title" style="max-width:720px;width:100%;background:#fff;border-radius:10px;padding:20px;box-shadow:0 20px 40px rgba(16,24,32,0.3);">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                                    <h3 id="mgm-tut-title" style="margin:0;color:' . esc_attr( $this->accent ) . ';font-size:20px;">' . esc_html__( 'Welcome to MGM — next steps', 'mgm-manager-enhanced' ) . '</h3>
                                    <button id="mgm-tut-close" aria-label="' . esc_attr__( 'Close tutorial', 'mgm-manager-enhanced' ) . '" style="background:transparent;border:none;font-size:20px;color:#9aa4b2;cursor:pointer;">&times;</button>
                                </div>
                                <div style="margin-top:12px;color:#42515a;font-size:15px;line-height:1.45;">
                                    <ol style="padding-left:18px;margin:0 0 12px 0;">
                                        <li><strong>' . esc_html__( 'What happens next', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'Our team will review your application within a few business days. We may contact you for verification or additional details.', 'mgm-manager-enhanced' ) . '</li>
                                        <li><strong>' . esc_html__( 'Edit your listing', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'You can edit clinic and doctor details from the WordPress dashboard after your listing is approved. If you are not yet a site user, we will reach out with instructions.', 'mgm-manager-enhanced' ) . '</li>
                                        <li><strong>' . esc_html__( 'Tips to make your listing stand out', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'Add a clear logo/photo, concise specialty labels, and a short description focused on services offered.', 'mgm-manager-enhanced' ) . '</li>
                                    </ol>
                                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:8px;">
                                        <a href="' . esc_url( add_query_arg( [], home_url( '/' ) ) ) . '" style="background:' . esc_attr( $this->accent ) . ';color:#fff;padding:10px 14px;border-radius:8px;font-weight:700;text-decoration:none;">' . esc_html__( 'Return to site', 'mgm-manager-enhanced' ) . '</a>
                                        <button id="mgm-tut-gotit" style="background:transparent;border:1px solid ' . esc_attr( $this->accent ) . ';color:' . esc_attr( $this->accent ) . ';padding:10px 14px;border-radius:8px;font-weight:700;cursor:pointer;">' . esc_html__( 'Got it', 'mgm-manager-enhanced' ) . '</button>
                                    </div>
                                    <p style="margin-top:10px;color:#6b7785;font-size:13px;">' . esc_html__( 'If you have any questions, reply to the confirmation email or contact the site admin.', 'mgm-manager-enhanced' ) . '</p>
                                </div>
                            </div>
                        </div>';

                        $tutorial_html .= '
                        <script>
                        (function(){
                            try {
                                var overlay = document.getElementById("mgm-first-time-tutorial-overlay");
                                if (!overlay) return;
                                var key = "mgm_tutorial_dismissed_' . esc_js( $dismiss_key ) . '";
                                if (sessionStorage && sessionStorage.getItem(key)) {
                                    return;
                                }
                                overlay.style.display = "flex";
                                var closeBtn = document.getElementById("mgm-tut-close");
                                var gotIt  = document.getElementById("mgm-tut-gotit");
                                function dismiss(){
                                    overlay.style.display = "none";
                                    try { if (sessionStorage) sessionStorage.setItem(key, "1"); } catch(e){}
                                }
                                if (closeBtn) closeBtn.addEventListener("click", function(e){ e.preventDefault(); dismiss(); });
                                if (gotIt) gotIt.addEventListener("click", function(e){ e.preventDefault(); dismiss(); });
                                overlay.addEventListener("click", function(e){ if (e.target === overlay) dismiss(); });
                                document.addEventListener("keydown", function(ev){ if (ev.key === "Escape") dismiss(); });
                            } catch (err) { if (window.console && console.log) console.log(err); }
                        })();
                        </script>';
                    }
                } else {
                    $errors[] = __( 'Error creating application. Please try again later.', 'mgm-manager-enhanced' );
                }
            }
        }

        $parents = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false, 'parent' => 0, 'orderby' => 'name' ] );

        $submit_label = $this->get_setting( 'clinic_apply_submit_label' );

        if ( $success ) {
            $success_text = $this->get_setting( 'clinic_apply_success' );
            if ( '' !== $success_text ) {
                $msg .= '<div class="mgm-alert mgm-alert--success">' . wp_kses_post( wpautop( $success_text ) ) . '</div>';
            }
        }

        if ( ! empty( $errors ) ) {
            $msg .= '<div class="mgm-alert mgm-alert--error"><strong>' . esc_html__( 'Please fix the items below and try again.', 'mgm-manager-enhanced' ) . '</strong><ul>';
            foreach ( $errors as $error ) {
                $msg .= '<li>' . esc_html( $error ) . '</li>';
            }
            $msg .= '</ul></div>';
        }

        if ( ! empty( $warnings ) ) {
            foreach ( $warnings as $warning ) {
                $msg .= '<div class="mgm-alert mgm-alert--warning">' . esc_html( $warning ) . '</div>';
            }
        }

        if ( $tutorial_html ) {
            $msg .= $tutorial_html;
        }

        $contact_field_count = 0;
        if ( ! empty( $phone_config['enabled'] ) ) {
            $contact_field_count++;
        }
        if ( ! empty( $website_config['enabled'] ) ) {
            $contact_field_count++;
        }
        $contact_half_class = $contact_field_count > 1 ? ' mgm-form-field--half' : '';

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'clinic_apply_heading' ) ); ?></h2>
            <?php
            $apply_intro = $this->get_setting( 'clinic_apply_intro' );
            if ( ! empty( $apply_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $apply_intro ) ) . '</div>';
            }
            echo $msg;
            ?>

            <form method="post" enctype="multipart/form-data" class="mgm-apply-form">
                <?php wp_nonce_field( self::NONCE_CLINIC_APPLY_ACTION, 'mgm_clinic_apply_nonce' ); ?>

                <div class="mgm-form-grid">
                    <?php if ( ! empty( $name_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field">
                            <label class="mgm-form-label" for="mgm_clinic_name">
                                <?php echo esc_html( $name_config['label'] ); ?><?php if ( ! empty( $name_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="text" class="mgm-input" id="mgm_clinic_name" name="mgm_clinic_name" value="<?php echo esc_attr( $sticky['name'] ); ?>"<?php echo ! empty( $name_config['placeholder'] ) ? ' placeholder="' . esc_attr( $name_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $name_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $name_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $name_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( ! empty( $phone_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field<?php echo $contact_half_class; ?>">
                            <label class="mgm-form-label" for="mgm_phone">
                                <?php echo esc_html( $phone_config['label'] ); ?><?php if ( ! empty( $phone_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="text" class="mgm-input" id="mgm_phone" name="mgm_phone" value="<?php echo esc_attr( $sticky['phone'] ); ?>"<?php echo ! empty( $phone_config['placeholder'] ) ? ' placeholder="' . esc_attr( $phone_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $phone_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $phone_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $phone_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( ! empty( $website_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field<?php echo $contact_half_class; ?>">
                            <label class="mgm-form-label" for="mgm_website">
                                <?php echo esc_html( $website_config['label'] ); ?><?php if ( ! empty( $website_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="url" class="mgm-input" id="mgm_website" name="mgm_website" value="<?php echo esc_attr( $sticky['website'] ); ?>"<?php echo ! empty( $website_config['placeholder'] ) ? ' placeholder="' . esc_attr( $website_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $website_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $website_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $website_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ( ! empty( $specialties_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $specialties_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $specialties_config['heading'] ); ?><?php if ( ! empty( $specialties_config['required'] ) ) : ?><span aria-hidden="true"> *</span><?php endif; ?></h3><?php endif; ?>
                    <?php if ( ! empty( $specialties_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $specialties_config['description'] ); ?></p><?php endif; ?>
                    <?php if ( ! empty( $specialties_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $specialties_config['helper'] ); ?></p><?php endif; ?>
                    <div class="mgm-specialty-grid">
                        <?php if ( ! is_wp_error( $parents ) ) : ?>
                            <?php foreach ( $parents as $p ) :
                                $children = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false, 'parent' => $p->term_id, 'orderby' => 'name' ] );
                                $is_checked = in_array( $p->term_id, $sticky['selected_specialties'], true );
                                $child_style = $is_checked ? '' : ' style="display:none;"';
                                ?>
                                <div class="mgm-specialty-parent">
                                    <label>
                                        <input type="checkbox" name="mgm_specialties[]" value="<?php echo esc_attr( $p->term_id ); ?>" <?php checked( $is_checked, true ); ?> data-is-parent="1">
                                        <span><?php echo esc_html( $p->name ); ?></span>
                                    </label>
                                    <div class="mgm-specialty-children mgm-children-container-<?php echo esc_attr( $p->term_id ); ?>"<?php echo $child_style; ?>>
                                        <?php if ( ! is_wp_error( $children ) && ! empty( $children ) ) : ?>
                                            <?php foreach ( $children as $ch ) : ?>
                                                <label>
                                                    <input type="checkbox" name="mgm_specialties[]" value="<?php echo esc_attr( $ch->term_id ); ?>" <?php checked( in_array( $ch->term_id, $sticky['selected_specialties'], true ), true ); ?>>
                                                    <span><?php echo esc_html( $ch->name ); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php else : ?>
                                            <div class="mgm-form-note"><?php esc_html_e( 'No registered sub-specialties.', 'mgm-manager-enhanced' ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mgm-clinic-new-specialties">
                        <?php if ( ! empty( $sticky['new_parents'] ) ) : ?>
                            <?php foreach ( $sticky['new_parents'] as $parent_name ) : ?>
                                <div class="mgm-new-special-block">
                                    <input type="text" class="mgm-input" name="mgm_specialty_new_parents[]" value="<?php echo esc_attr( $parent_name ); ?>"<?php echo ! empty( $specialties_config['new_placeholder'] ) ? ' placeholder="' . esc_attr( $specialties_config['new_placeholder'] ) . '"' : ''; ?>>
                                    <button type="button" class="button mgm-remove-spec"><?php esc_html_e( 'Remove', 'mgm-manager-enhanced' ); ?></button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="button mgm-btn-small" data-clinic-specialty-new-add="1">＋ <?php echo esc_html( $specialties_config['add_button'] ); ?></button>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $locations_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $locations_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $locations_config['heading'] ); ?><?php if ( ! empty( $locations_config['required'] ) ) : ?><span aria-hidden="true"> *</span><?php endif; ?></h3><?php endif; ?>
                    <?php if ( ! empty( $locations_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $locations_config['description'] ); ?></p><?php endif; ?>
                    <?php if ( ! empty( $locations_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $locations_config['helper'] ); ?></p><?php endif; ?>
                    <div class="mgm-location-list" id="mgm-apply-locations">
                        <?php
                        $location_values = ! empty( $sticky['locations'] ) ? $sticky['locations'] : [ '' ];
                        foreach ( $location_values as $index => $value ) :
                            ?>
                            <div class="mgm-location-row">
                                <input type="text" class="mgm-input" name="mgm_locations[]" value="<?php echo esc_attr( $value ); ?>"<?php echo ! empty( $locations_config['placeholder'] ) ? ' placeholder="' . esc_attr( $locations_config['placeholder'] ) . '"' : ''; ?>>
                                <button type="button" class="mgm-remove-location" data-remove-location><?php esc_html_e( 'Remove', 'mgm-manager-enhanced' ); ?></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button mgm-btn-small mgm-add-location" data-add-location>＋ <?php echo esc_html( $locations_config['add_button'] ); ?></button>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $short_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $short_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $short_config['heading'] ); ?></h3><?php endif; ?>
                    <div class="mgm-form-field">
                        <label class="mgm-form-label" for="mgm_short_description">
                            <?php echo esc_html( $short_config['label'] ); ?><?php if ( ! empty( $short_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                        </label>
                        <textarea class="mgm-textarea" id="mgm_short_description" name="mgm_short_description" rows="4"<?php echo ! empty( $short_config['placeholder'] ) ? ' placeholder="' . esc_attr( $short_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $short_config['required'] ) ? ' required aria-required="true"' : ''; ?>><?php echo esc_textarea( $sticky['short'] ); ?></textarea>
                        <?php if ( ! empty( $short_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $short_config['helper'] ); ?></p><?php endif; ?>
                    </div>
                    <?php if ( ! empty( $logo_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field">
                            <label class="mgm-form-label" for="mgm_logo">
                                <?php echo esc_html( wp_strip_all_tags( $logo_config['label'] ) ); ?><?php if ( ! empty( $logo_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="file" id="mgm_logo" name="mgm_logo" accept="image/*"<?php echo ! empty( $logo_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $logo_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $logo_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php elseif ( ! empty( $logo_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <div class="mgm-form-field">
                        <label class="mgm-form-label" for="mgm_logo">
                            <?php echo esc_html( wp_strip_all_tags( $logo_config['label'] ) ); ?><?php if ( ! empty( $logo_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                        </label>
                        <input type="file" id="mgm_logo" name="mgm_logo" accept="image/*"<?php echo ! empty( $logo_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                        <?php if ( ! empty( $logo_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $logo_config['helper'] ); ?></p><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $custom_fields ) ) : ?>
                    <div class="mgm-fieldset">
                        <h3 class="mgm-fieldset-title"><?php esc_html_e( 'Additional information', 'mgm-manager-enhanced' ); ?></h3>
                        <div class="mgm-custom-field-grid">
                            <?php foreach ( $custom_fields as $field ) :
                                if ( empty( $field['key'] ) ) {
                                    continue;
                                }
                                $field_key   = $field['key'];
                                $field_id    = 'mgm-custom-' . $field_key;
                                $field_name  = 'mgm_custom_' . $field_key;
                                $field_value = isset( $sticky['custom'][ $field_key ] ) ? $sticky['custom'][ $field_key ] : '';
                                $field_type  = isset( $field['type'] ) ? $field['type'] : 'text';
                                $field_classes = 'mgm-form-field';
                                if ( isset( $field['width'] ) && 'half' === $field['width'] ) {
                                    $field_classes .= ' mgm-form-field--half';
                                }
                                ?>
                                <div class="<?php echo esc_attr( $field_classes ); ?>">
                                    <label class="mgm-form-label" for="<?php echo esc_attr( $field_id ); ?>">
                                        <?php echo esc_html( $field['label'] ); ?><?php echo ! empty( $field['required'] ) ? ' <span aria-hidden="true">*</span>' : ''; ?>
                                    </label>
                                    <?php
                                    $required_attr = ! empty( $field['required'] ) ? ' required aria-required="true"' : '';
                                    $placeholder   = ! empty( $field['placeholder'] ) ? $field['placeholder'] : '';
                                    switch ( $field_type ) {
                                        case 'textarea':
                                            printf(
                                                '<textarea class="mgm-textarea" id="%1$s" name="%2$s"%3$s placeholder="%4$s">%5$s</textarea>',
                                                esc_attr( $field_id ),
                                                esc_attr( $field_name ),
                                                $required_attr,
                                                esc_attr( $placeholder ),
                                                esc_textarea( $field_value )
                                            );
                                            break;
                                        case 'select':
                                            echo '<select class="mgm-select-field" id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $field_name ) . '"' . $required_attr . '>';
                                            if ( $placeholder ) {
                                                echo '<option value="">' . esc_html( $placeholder ) . '</option>';
                                            }
                                            if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                                                foreach ( $field['options'] as $option ) {
                                                    printf(
                                                        '<option value="%1$s" %3$s>%2$s</option>',
                                                        esc_attr( $option ),
                                                        esc_html( $option ),
                                                        selected( $field_value, $option, false )
                                                    );
                                                }
                                            }
                                            echo '</select>';
                                            break;
                                        case 'email':
                                        case 'url':
                                        case 'tel':
                                        case 'text':
                                        default:
                                            $type_attr = in_array( $field_type, [ 'email', 'url', 'tel' ], true ) ? $field_type : 'text';
                                            printf(
                                                '<input type="%1$s" class="mgm-input" id="%2$s" name="%3$s" value="%4$s" placeholder="%5$s"%6$s>',
                                                esc_attr( $type_attr ),
                                                esc_attr( $field_id ),
                                                esc_attr( $field_name ),
                                                esc_attr( $field_value ),
                                                esc_attr( $placeholder ),
                                                $required_attr
                                            );
                                            break;
                                    }
                                    if ( ! empty( $field['helper'] ) ) {
                                        echo '<p class="mgm-field-helper">' . esc_html( $field['helper'] ) . '</p>';
                                    }
                                    ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( ! empty( $doctors_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $doctors_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $doctors_config['heading'] ); ?></h3><?php endif; ?>
                    <?php if ( ! empty( $doctors_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $doctors_config['description'] ); ?></p><?php endif; ?>
                    <div id="mgm-doctor-blocks" style="display:flex;flex-direction:column;gap:12px;"></div>
                    <button id="mgm-add-doctor" type="button" class="button mgm-btn-small" style="background:<?php echo esc_attr( $this->accent ); ?>;color:#fff;border:none;padding:8px 10px;border-radius:6px;">
                        ＋ <?php echo esc_html( $doctors_config['add_button'] ); ?>
                    </button>
                </div>
                <?php endif; ?>

                <button type="submit" class="mgm-btn"><?php echo esc_html( $submit_label ); ?></button>
            </form>

            <?php echo $overlay_markup; ?>
        </div>

        <script>
        (function(){
            var specialtyPlaceholder = '<?php echo esc_js( $specialties_config['new_placeholder'] ); ?>';
            var locationPlaceholder = '<?php echo esc_js( $locations_config['placeholder'] ); ?>';
            function refreshLocationButtons(){
                var rows = document.querySelectorAll('#mgm-apply-locations .mgm-location-row');
                rows.forEach(function(row){
                    var removeBtn = row.querySelector('[data-remove-location]');
                    if (!removeBtn) { return; }
                    if (rows.length <= 1) {
                        removeBtn.style.display = 'none';
                        removeBtn.setAttribute('aria-disabled', 'true');
                    } else {
                        removeBtn.style.display = '';
                        removeBtn.removeAttribute('aria-disabled');
                    }
                });
            }

            document.addEventListener('click', function(e){
                if (!e.target) { return; }

                if ( e.target.matches('[data-clinic-specialty-new-add]') ) {
                var otherInput = document.createElement('input');
                otherInput.type = 'text';
                otherInput.name = 'mgm_doctor_specialty[' + idx + '][]';
                otherInput.placeholder = 'Other specialty';
                otherInput.style.padding = '8px';
                otherInput.style.borderRadius = '6px';
                otherInput.style.border = '1px solid #e9eef0';
                otherInput.style.minWidth = '160px';
                container.appendChild(otherInput);

                return container;
            }

            var doctorBlocksContainer = document.getElementById('mgm-doctor-blocks');
            var addDoctorBtn = document.getElementById('mgm-add-doctor');
            if (doctorBlocksContainer && addDoctorBtn) {
                var doctorIndex = 0;

                function createDoctorBlock(idx) {
                    var wrapper = document.createElement('div');
                    wrapper.className = 'mgm-doctor-block';
                    wrapper.style.border = '1px solid #eef2f2';
                    wrapper.style.padding = '12px';
                    wrapper.style.borderRadius = '8px';
                    wrapper.style.background = '#fff';
                    wrapper.style.position = 'relative';
                    wrapper.style.marginBottom = '8px';

                    var removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'button mgm-remove-doctor';
                    removeBtn.style.position = 'absolute';
                    removeBtn.style.right = '10px';
                    removeBtn.style.top = '10px';
                    removeBtn.textContent = 'Remove doctor';
                    wrapper.appendChild(removeBtn);

                    var html = '<p><label>Doctor name</label><br/><input type="text" name="mgm_doctor_name[]" style="width:100%;padding:8px;border-radius:6px;border:1px solid #e9eef0;"></p>';
                    html += '<p style="display:flex;gap:8px;"><span style="flex:1;"><label>Email</label><br/><input type="email" name="mgm_doctor_email[]" style="width:100%;padding:8px;border-radius:6px;border:1px solid #e9eef0;"></span><span style="flex:1;"><label>Phone</label><br/><input type="text" name="mgm_doctor_phone[]" style="width:100%;padding:8px;border-radius:6px;border:1px solid #e9eef0;"></span></p>';
                    html += '<p><label>Specialties (from clinic)</label><br/></p>';
                    html += '<div class="mgm-doc-spec-container"></div>';
                    html += '<p><label>Short description</label><br/><textarea name="mgm_doctor_description[]" rows="3" style="width:100%;padding:8px;border-radius:6px;border:1px solid #e9eef0;"></textarea></p>';
                    html += '<p><label>Photo (optional) JPG/PNG/WEBP <= 3MB</label><br/><input type="file" name="mgm_doctor_photo_' + idx + '" accept="image/*"></p>';

                    wrapper.insertAdjacentHTML('beforeend', html);

                    var allowedSpecs = getClinicSelectedSpecialties();
                    var specContainer = wrapper.querySelector('.mgm-doc-spec-container');
                    var checkboxes = createSpecCheckboxesForDoctor(idx, allowedSpecs);
                    specContainer.appendChild(checkboxes);

                    return wrapper;
                }

                addDoctorBtn.addEventListener('click', function(e){
                    e.preventDefault();
                    var block = createDoctorBlock(doctorIndex);
                    doctorBlocksContainer.appendChild(block);
                    doctorIndex++;
                    block.scrollIntoView({behavior:'smooth', block:'center'});
                });

                document.addEventListener('click', function(e){
                    if (e.target && e.target.classList && e.target.classList.contains('mgm-remove-doctor')) {
                        e.preventDefault();
                        var parent = e.target.closest('.mgm-doctor-block');
                        if (parent) parent.parentNode.removeChild(parent);
                    }
                });

                function refreshDoctorBlockSpecialties() {
                    var allowed = getClinicSelectedSpecialties();
                    var docBlocks = document.querySelectorAll('.mgm-doctor-block');
                    docBlocks.forEach(function(block, idx){
                        var cont = block.querySelector('.mgm-doc-spec-container');
                        if (!cont) return;
                        var checkedValues = [];
                        cont.querySelectorAll('input[type="checkbox"]').forEach(function(cb){
                            if (cb.checked) checkedValues.push(cb.value);
                        });
                        cont.innerHTML = '';
                        var newCheckboxes = createSpecCheckboxesForDoctor(idx, allowed);
                        cont.appendChild(newCheckboxes);
                        cont.querySelectorAll('input[type="checkbox"]').forEach(function(cb){
                            if (checkedValues.indexOf(cb.value) !== -1) cb.checked = true;
                        });
                    });
                }

                document.addEventListener('change', function(e){
                    var el = e.target;
                    if (!el) return;
                    if ( el.name === 'mgm_specialties[]' || el.name === 'mgm_specialty_others[]' ) {
                        refreshDoctorBlockSpecialties();
                    }
                });

                document.addEventListener('click', function(e){
                    if ( e.target && ( e.target.matches('[data-clinic-specialty-other-add]') || e.target.classList && e.target.classList.contains('mgm-remove-spec') ) ) {
                        setTimeout(refreshDoctorBlockSpecialties, 80);
                    }
                });
            }
        })();

        (function(){
            var specialties = (window.mgmManager && Array.isArray(window.mgmManager.specialties)) ? window.mgmManager.specialties : [];

            function getClinicSelectedSpecialties() {
                var selected = [];
                document.querySelectorAll('input[name="mgm_specialties[]"]:checked').forEach(function(cb){
                    var id = parseInt(cb.value, 10);
                    var found = specialties.find(function(s){ return s.id === id; });
                    if (found) selected.push({ id: found.id, name: found.name, is_term: true });
                });
                document.querySelectorAll('.mgm-clinic-other-specialties input[name="mgm_specialty_others[]"], .mgm-clinic-other-specialties input[type="text"]').forEach(function(inp){
                    var val = (inp.value || '').trim();
                    if ( val === '' ) return;
                    selected.push({ id: val, name: val, is_term: false });
                });
                var uniq = []; var seen = {};
                selected.forEach(function(s){
                    var key = String(s.name).toLowerCase();
                    if (!seen[key]) { seen[key]=true; uniq.push(s); }
                });
                return uniq;
            }

            // Clinic apply form helpers (toggle child lists and dynamic add)
            document.addEventListener('click', function(e){
                if (!e.target) return;

                // Add new parent specialty block
                if (e.target && e.target.matches('[data-clinic-specialty-new-add]')) {
                    e.preventDefault();
                    var max = parseInt(window.mgmManager && window.mgmManager.max_specialties ? window.mgmManager.max_specialties : 6, 10);
                    var current = computeCurrentSpecialtyCount();
                    if (current >= max) {
                        alert('You may only select up to ' + max + ' specialties. Remove one to add another.');
                        return;
                    }

                    var wrapper = document.querySelector('.mgm-clinic-new-specialties');
                    if (!wrapper) { return; }
                    var div = document.createElement('div');
                    div.className = 'mgm-new-special-block';
                    var placeholderAttr = specialtyPlaceholder ? ' placeholder="' + specialtyPlaceholder.replace(/"/g, '&quot;') + '"' : '';
                    div.innerHTML = '<input type="text" class="mgm-input" name="mgm_specialty_new_parents[]"' + placeholderAttr + '> <button type="button" class="button mgm-remove-spec"><?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?></button>';
                    wrapper.appendChild(div);
                    document.dispatchEvent(new Event('change'));
                }

                if ( e.target.classList && e.target.classList.contains('mgm-remove-spec') ) {
                    e.preventDefault();
                    var parent = e.target.closest('.mgm-new-special-block');
                    if ( parent ) {
                        parent.parentNode.removeChild(parent);
                    }
                    document.dispatchEvent(new Event('change'));
                }

                if ( e.target.matches('[data-add-location]') ) {
                    e.preventDefault();
                    var list = document.getElementById('mgm-apply-locations');
                    if (!list) { return; }
                    var row = document.createElement('div');
                    row.className = 'mgm-location-row';
                    var locPlaceholderAttr = locationPlaceholder ? ' placeholder="' + locationPlaceholder.replace(/"/g, '&quot;') + '"' : '';
                    row.innerHTML = '<input type="text" class="mgm-input" name="mgm_locations[]"' + locPlaceholderAttr + '> <button type="button" class="mgm-remove-location" data-remove-location><?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?></button>';
                    list.appendChild(row);
                    refreshLocationButtons();
                }

                if ( e.target.matches('[data-remove-location]') ) {
                    e.preventDefault();
                    var row = e.target.closest('.mgm-location-row');
                    if (row && row.parentNode) {
                        row.parentNode.removeChild(row);
                        refreshLocationButtons();
                    if (!wrapper) return;
                    var div = document.createElement('div');
                    div.className = 'mgm-new-special-block';
                    div.style.border = '1px solid #eef2f2';
                    div.style.padding = '8px';
                    div.style.marginBottom = '8px';
                    div.innerHTML = '<input type="text" name="mgm_specialty_new_parents[]" placeholder="New specialty (parent)" style="padding:8px;border-radius:6px;border:1px solid #e9eef0;width:60%;"> <button type="button" class="button mgm-remove-spec">Remove</button>';
                    wrapper.appendChild(div);
                    document.dispatchEvent(new Event('change'));
                    return;
                }

                // Remove spec block (new parent or new child)
                if (e.target && e.target.classList && e.target.classList.contains('mgm-remove-spec')) {
                    e.preventDefault();
                    var parent = e.target.closest('.mgm-new-special-block');
                    if (parent) parent.parentNode.removeChild(parent);
                    else {
                        // remove older child input wrappers
                        var inpParent = e.target.parentNode;
                        if (inpParent && inpParent.parentNode) inpParent.parentNode.removeChild(inpParent);
                    }
                    document.dispatchEvent(new Event('change'));
                    return;
                }

            document.addEventListener('change', function(e){
                var el = e.target;
                if (!el) { return; }
                if ( el.name === 'mgm_specialties[]' || el.name === 'mgm_specialty_others[]' || el.name === 'mgm_specialty_new_parents[]' ) {
                    document.dispatchEvent(new Event('change'));
                }
            });

            refreshLocationButtons();
        })();
        </script>
        <?php
        return ob_get_clean();
    }
    public function shortcode_clinic_directory( $atts ) {
        $atts = shortcode_atts( [ 'posts_per_page' => -1 ], $atts, 'mgm_find_clinic' );
        // Only show parent/top-level specialties for filter (to reduce clutter)
        $terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => true, 'parent' => 0, 'orderby' => 'name' ] );
        $args = [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        $clinics = get_posts( $args );
                // Toggle child list visibility when parent checkbox clicked
                if (e.target && e.target.matches('input[name="mgm_specialties[]"]')) {
                    var cb = e.target;
                    var pid = cb.value;
                    var container = document.querySelector('.mgm-children-container-' + pid);
                    if (container) {
                        container.style.display = cb.checked ? '' : 'none';
                    }
                }
            });

            // initial hide/show children based on initial checked state
            document.querySelectorAll('input[name="mgm_specialties[]"]').forEach(function(cb){
                var pid = cb.value;
                // only apply to parent checkboxes (they have data-is-parent="1")
                if (cb.dataset && cb.dataset.isParent) {
                    var container = document.querySelector('.mgm-children-container-' + pid);
                    if (container) container.style.display = cb.checked ? '' : 'none';
                }
            });
        })();

        /* ---------------------------
           Info popup handling (doctor list + clinic directory)
           - will not show an empty image box; close button is only shown on mobile
           - doctors list in popup becomes scrollable if it contains more than 4 entries
           --------------------------- */
        (function(){
            function closePopup(overlay) {
                if (!overlay) return;
                document.body.removeChild(overlay);
                document.body.style.overflow = '';
            }

            document.addEventListener('click', function(e){
                var btn = e.target.closest('.mgm-info-btn');
                if (!btn) return;
                e.preventDefault();

                // retrieve data from hidden container within same item (doctor-line or clinic-card)
                var container = btn.closest('.mgm-doctor-line, .mgm-clinic-line, .mgm-clinic-card, .mgm-card, .mgm-doctor-block, .mgm-horizontal-clinic-card');
                var dataNode = container ? container.querySelector('.mgm-info-popup-data') : null;

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'clinic_directory_heading' ) ); ?></h2>
            <?php
            $clinic_intro = $this->get_setting( 'clinic_directory_intro' );
            if ( ! empty( $clinic_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $clinic_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                    <input class="mgm-clinic-search mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'clinic_directory_search_placeholder' ) ); ?>" />
                    <select class="mgm-clinic-specialty mgm-select">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'clinic_directory_all_specialties' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mgm-result-count" role="status" aria-live="polite"></div>
                // fallback to attributes on the button if needed
                var logoHtml = '';
                var clinicName = '';
                var specs = '';
                var website = '';
                var description = '';
                var doctorsHtml = '';

                if (dataNode) {
                    var logoNode = dataNode.querySelector('.mgm-popup-logo-html');
                    logoHtml = logoNode ? logoNode.innerHTML.trim() : '';

                    var nameNode = dataNode.querySelector('.mgm-popup-clinic-name');
                    clinicName = nameNode ? nameNode.textContent : '';

                    var specsNode = dataNode.querySelector('.mgm-popup-specs');
                    specs = specsNode ? specsNode.textContent : '';

                    var websiteNode = dataNode.querySelector('.mgm-popup-website');
                    website = websiteNode ? websiteNode.getAttribute('href') : '';

                    var descNode = dataNode.querySelector('.mgm-popup-description');
                    description = descNode ? descNode.textContent : '';

                    var docsNode = dataNode.querySelector('.mgm-popup-doctors-html, .mgm-popup-doctors-list');
                    doctorsHtml = docsNode ? docsNode.innerHTML : '';

                } else {
                    logoHtml = btn.getAttribute('data-logo') || '';
                    clinicName = btn.getAttribute('data-clinic-name') || '';
                    specs = btn.getAttribute('data-specs') || '';
                    website = btn.getAttribute('data-website') || '';
                    description = btn.getAttribute('data-description') || '';
                    doctorsHtml = btn.getAttribute('data-doctors-html') || '';
                }

                var overlay = document.createElement('div');
                overlay.className = 'mgm-info-popup-overlay';
                overlay.tabIndex = -1;

                var card = document.createElement('div');
                card.className = 'mgm-info-popup-card';
                card.setAttribute('role', 'dialog');
                card.setAttribute('aria-modal', 'true');
                card.setAttribute('aria-label', clinicName ? 'Clinic information: ' + clinicName : 'Clinic information');

                // Only create a close button on small screens (mobile)
                var showCloseBtn = window.matchMedia && window.matchMedia('(max-width:599px)').matches;
                var closeBtn = null;
                if (showCloseBtn) {
                    closeBtn = document.createElement('button');
                    closeBtn.className = 'mgm-info-popup-close';
                    closeBtn.setAttribute('aria-label', 'Close');
                    closeBtn.innerHTML = '&times;';
                    card.appendChild(closeBtn);
                }

                // Only add a logo block if we actually have logoHtml content
                if (logoHtml) {
                    var logoDiv = document.createElement('div');
                    logoDiv.className = 'mgm-popup-logo';
                    logoDiv.innerHTML = logoHtml;
                    card.appendChild(logoDiv);
                }

                var bodyDiv = document.createElement('div');
                bodyDiv.className = 'mgm-popup-body';

                // Title row: clinic name
                var titleRow = document.createElement('div');
                titleRow.style.display = 'flex';
                titleRow.style.alignItems = 'center';
                titleRow.style.justifyContent = 'space-between';
                titleRow.style.gap = '8px';

                var title = document.createElement('h4');
                title.className = 'mgm-popup-title';
                title.style.margin = '0';
                title.style.flex = '1';
                title.textContent = clinicName || '';

                                <!-- hidden popup data used by JS -->
                                <div class="mgm-info-popup-data" style="display:none;">
                                    <?php if ( $logo_inner ) : ?>
                                        <div class="mgm-popup-logo-html"><?php echo $logo_inner; ?></div>
                                    <?php endif; ?>
                                    <div class="mgm-popup-clinic-name"><?php echo esc_html( get_the_title( $clinic->ID ) ); ?></div>
                                    <div class="mgm-popup-specs"><?php echo esc_html( $specs_csv_names ); ?></div>
                                    <?php if ( ! empty( $short ) ) : ?>
                                        <div class="mgm-popup-description"><?php echo esc_html( $short ); ?></div>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $doctors_markup ) ) : ?>
                                        <?php echo $doctors_markup; ?>
                                    <?php endif; ?>
                                    <?php if ( $website ) : ?>
                                        <a class="mgm-popup-website" href="<?php echo esc_url( $website ); ?>"><?php echo esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ); ?></a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php
                        endforeach;
                    else :
                        echo '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';
                    endif;
                    ?>
                </div>
                titleRow.appendChild(title);

                var specEl = document.createElement('div');
                specEl.className = 'mgm-popup-specs';
                specEl.textContent = specs || '';

                // description (if present)
                if (description) {
                    var descEl = document.createElement('div');
                    descEl.className = 'mgm-popup-description';
                    descEl.style.marginTop = '8px';
                    descEl.style.color = '#42515a';
                    descEl.style.fontSize = '14px';
                    descEl.textContent = description;
                    bodyDiv.appendChild(titleRow);
                    if (specEl.textContent) bodyDiv.appendChild(specEl);
                    bodyDiv.appendChild(descEl);
                } else {
                    bodyDiv.appendChild(titleRow);
                    if (specEl.textContent) bodyDiv.appendChild(specEl);
                }

                // doctorsHtml (if present) — insert under header
                if (doctorsHtml) {
                    var docsContainer = document.createElement('div');
                    docsContainer.className = 'mgm-popup-doctors-list';
                    docsContainer.style.marginTop = '12px';
                    docsContainer.innerHTML = doctorsHtml;
                    // make scrollable if more than 4 top-level child entries
                    try {
                        var childCount = docsContainer.children.length;
                        if (childCount > 4) {
                            docsContainer.style.maxHeight = (4 * 72) + 'px'; // approx 4 rows at 72px each
                            docsContainer.style.overflowY = 'auto';
                        }
                    } catch (err) { /* ignore */ }
                    bodyDiv.appendChild(docsContainer);
                }

                // website link
                if (website) {
                    var websiteEl = document.createElement('div');
                    websiteEl.style.marginTop = '8px';
                    var a = document.createElement('a');
                    a.className = 'mgm-popup-website';
                    a.href = website;
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                    try {
                        a.textContent = (new URL(website)).host;
                    } catch (err) {
                        a.textContent = website;
                    }
                    websiteEl.appendChild(a);
                    bodyDiv.appendChild(websiteEl);
                }

                card.appendChild(bodyDiv);
                overlay.appendChild(card);
                document.body.appendChild(overlay);
                document.body.style.overflow = 'hidden';

                // event handlers for close and links
                if (closeBtn) {
                    closeBtn.addEventListener('click', function(e){
                        e.stopPropagation();
                        closePopup(overlay);
                    });
                }

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'doctor_directory_heading' ) ); ?></h2>
            <?php
            $doctor_intro = $this->get_setting( 'doctor_directory_intro' );
            if ( ! empty( $doctor_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $doctor_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                    <input class="mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'doctor_directory_search_placeholder' ) ); ?>" aria-label="<?php esc_attr_e( 'Search doctors', 'mgm-manager-enhanced' ); ?>"/>
                    <select class="mgm-specialty-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by specialty', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_directory_specialty_placeholder' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="mgm-clinic-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by clinic', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_directory_clinic_placeholder' ) ); ?></option>
                        <?php foreach ( $clinics as $c ) : ?>
                            <option value="<?php echo esc_attr( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                overlay.addEventListener('click', function(ev){
                    if (ev.target === overlay) closePopup(overlay);
                });

                card.querySelectorAll('a').forEach(function(link){
                    link.addEventListener('click', function(){
                        // allow navigation then close popup
                        setTimeout(function(){ closePopup(overlay); }, 200);
                    });
                });

                function escHandler(ev){
                    if (ev.key === 'Escape') {
                        closePopup(overlay);
                        document.removeEventListener('keydown', escHandler);
                    }
                }
                document.addEventListener('keydown', escHandler);
            });
        })();

        // ---------------------------
        // Clinic apply form: live enforcement of max specialties
        // ---------------------------
        (function(){
            var maxAllowed = parseInt(window.mgmManager && window.mgmManager.max_specialties ? window.mgmManager.max_specialties : 6, 10);

            function computeCurrentSpecialtyCount() {
                var items = [];
                // checked term checkboxes
                document.querySelectorAll('input[name="mgm_specialties[]"]:checked').forEach(function(cb){
                    items.push(String(cb.value));
                });
                // new parents
                document.querySelectorAll('input[name="mgm_specialty_new_parents[]"]').forEach(function(inp){
                    var v = (inp.value || '').trim();
                    if (v) items.push(v);
                });
                // legacy others
                document.querySelectorAll('input[name="mgm_specialty_others[]"]').forEach(function(inp){
                    var v = (inp.value || '').trim();
                    if (v) items.push(v);
                });

                // dedupe case-insensitive
                var seen = {};
                var count = 0;
                items.forEach(function(it){
                    var key = String(it).toLowerCase();
                    if (!seen[key]) { seen[key] = true; count++; }
                });
                return count;
            }

            function refreshSpecialtyControls() {
                var current = computeCurrentSpecialtyCount();
                var form = document.querySelector('form');
                if (!form) return;

                var msgId = 'mgm-spec-limit-msg';
                var existingMsg = document.getElementById(msgId);

                if (current >= maxAllowed) {
                    // disable unchecked checkboxes
                    document.querySelectorAll('input[name="mgm_specialties[]"]').forEach(function(cb){
                        if (!cb.checked) cb.disabled = true;
                    });
                    // disable add buttons
                    document.querySelectorAll('button[data-clinic-specialty-new-add]').forEach(function(btn){
                        btn.disabled = true;
                        btn.setAttribute('aria-disabled', 'true');
                    });
                    // show message
                    if (!existingMsg) {
                        var div = document.createElement('div');
                        div.id = msgId;
                        div.style.marginTop = '8px';
                        div.style.padding = '10px';
                        div.style.background = '#fff4e5';
                        div.style.color = '#6a3b00';
                        div.style.borderRadius = '6px';
                        div.textContent = 'You have reached the maximum of ' + maxAllowed + ' specialties. Remove one to add another.';
                        form.insertBefore(div, form.firstChild);
                    }
                } else {
                    // re-enable
                    document.querySelectorAll('input[name="mgm_specialties[]"]').forEach(function(cb){
                        cb.disabled = false;
                    });
                    document.querySelectorAll('button[data-clinic-specialty-new-add]').forEach(function(btn){
                        btn.disabled = false;
                        btn.removeAttribute('aria-disabled');
                    });
                    if (existingMsg) existingMsg.parentNode.removeChild(existingMsg);
                }
            }

            // Run on input/change events relevant to specialties
            document.addEventListener('change', function(e){
                var el = e.target;
                if (!el) return;
                if ( el.name === 'mgm_specialties[]' || el.name === 'mgm_specialty_others[]' || el.name === 'mgm_specialty_new_parents[]' ) {
                    // slight delay to let the value update
                    setTimeout(refreshSpecialtyControls, 10);
                }
            });

            document.addEventListener('input', function(e){
                var el = e.target;
                if (!el) return;
                if ( el.name === 'mgm_specialty_others[]' || el.name === 'mgm_specialty_new_parents[]' ) {
                    setTimeout(refreshSpecialtyControls, 10);
                }
            });

            // Also run on clicks that may add/remove blocks
            document.addEventListener('click', function(e){
                if (!e.target) return;
                if ( e.target.matches('[data-clinic-specialty-new-add], .mgm-remove-spec' ) ) {
                    setTimeout(refreshSpecialtyControls, 80);
                }
            });

            // initial run
            setTimeout(refreshSpecialtyControls, 50);
        })();

    });
})();
JS;
    }

    /* ---------------------------
       Shortcodes & rendering
       --------------------------- */

    private function get_clinic_apply_link() {
        if ( null !== $this->clinic_apply_link_cache ) {
            return $this->clinic_apply_link_cache;
        }

        $apply_page = get_page_by_title( 'Apply to Register a Clinic' );
        if ( ! $apply_page ) {
            $pages = get_posts( [
                'post_type'      => 'page',
                'post_status'    => [ 'publish', 'draft' ],
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ] );

            if ( ! empty( $pages ) ) {
                foreach ( $pages as $pid ) {
                    $content = get_post_field( 'post_content', $pid );
                    if ( stripos( $content, '[mgm_clinic_apply' ) !== false ) {
                        $apply_page = get_post( $pid );
                        break;
                    }
                }
            }
        }

        $this->clinic_apply_link_cache = $apply_page ? esc_url( get_permalink( $apply_page ) ) : esc_url( home_url( '/' ) );

        return $this->clinic_apply_link_cache;
    }

    public function shortcode_clinic_apply() {
        $msg = '';
        $success = false;
        $overlay_markup = '';
        $tutorial_html = '';

        $custom_fields = $this->get_setting( 'clinic_apply_form_fields' );
        if ( ! is_array( $custom_fields ) ) {
            $custom_fields = [];
        } else {
            $custom_fields = array_values( $custom_fields );
        }

        $core_fields = $this->get_clinic_apply_core_fields();
        $core_defaults = $this->get_clinic_apply_core_field_defaults();
        $name_config        = isset( $core_fields['name'] ) ? $core_fields['name'] : $core_defaults['name'];
        $phone_config       = isset( $core_fields['phone'] ) ? $core_fields['phone'] : $core_defaults['phone'];
        $website_config     = isset( $core_fields['website'] ) ? $core_fields['website'] : $core_defaults['website'];
        $specialties_config = isset( $core_fields['specialties'] ) ? $core_fields['specialties'] : $core_defaults['specialties'];
        $locations_config   = isset( $core_fields['locations'] ) ? $core_fields['locations'] : $core_defaults['locations'];
        $short_config       = isset( $core_fields['short'] ) ? $core_fields['short'] : $core_defaults['short'];
        $logo_config        = isset( $core_fields['logo'] ) ? $core_fields['logo'] : $core_defaults['logo'];
        $doctors_config     = isset( $core_fields['doctors'] ) ? $core_fields['doctors'] : $core_defaults['doctors'];

        $sticky = [
            'name'                 => '',
            'phone'                => '',
            'website'              => '',
            'short'                => '',
            'locations'            => [],
            'selected_specialties' => [],
            'new_parents'          => [],
            'other_specialties'    => [],
            'custom'               => [],
        ];

        $errors            = [];
        $warnings          = [];
        $custom_submission = [];
        $is_first_time_provider = false;
        $dismiss_key       = '';
        $search_identifier = '';

        if ( isset( $_POST['mgm_clinic_apply_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgm_clinic_apply_nonce'] ) ), self::NONCE_CLINIC_APPLY_ACTION ) ) {
            $name    = '';
            if ( ! empty( $name_config['enabled'] ) ) {
                $name = sanitize_text_field( wp_unslash( $_POST['mgm_clinic_name'] ?? '' ) );
            }

            $phone = '';
            if ( ! empty( $phone_config['enabled'] ) ) {
                $phone = sanitize_text_field( wp_unslash( $_POST['mgm_phone'] ?? '' ) );
            }

            $website = '';
            if ( ! empty( $website_config['enabled'] ) ) {
                $website = esc_url_raw( wp_unslash( $_POST['mgm_website'] ?? '' ) );
            }

            $short = '';
            if ( ! empty( $short_config['enabled'] ) ) {
                $short = sanitize_textarea_field( wp_unslash( $_POST['mgm_short_description'] ?? '' ) );
            }

            $sticky['name']    = $name;
            $sticky['phone']   = $phone;
            $sticky['website'] = $website;
            $sticky['short']   = $short;

            $locations = [];
            if ( ! empty( $locations_config['enabled'] ) ) {
                if ( ! empty( $_POST['mgm_locations'] ) && is_array( $_POST['mgm_locations'] ) ) {
                    foreach ( $_POST['mgm_locations'] as $loc ) {
                        $loc = sanitize_text_field( wp_unslash( $loc ) );
                        if ( '' !== $loc ) {
                            $locations[] = $loc;
                        }
                    }
                }
            }
            $sticky['locations'] = $locations;

            $special_terms_to_set = [];
            $clinic_added_term_ids = [];
            $selected_specialties = [];

            $new_parent_values = [];
            $other_specialty_values = [];

            if ( ! empty( $specialties_config['enabled'] ) ) {
                if ( ! empty( $_POST['mgm_specialties'] ) && is_array( $_POST['mgm_specialties'] ) ) {
                    foreach ( $_POST['mgm_specialties'] as $s ) {
                        if ( is_numeric( $s ) ) {
                            $id = intval( $s );
                            if ( $id > 0 ) {
                                $special_terms_to_set[] = $id;
                                $selected_specialties[] = $id;
                            }
                        }
                    }
                }

                if ( ! empty( $_POST['mgm_specialty_new_parents'] ) && is_array( $_POST['mgm_specialty_new_parents'] ) ) {
                    foreach ( $_POST['mgm_specialty_new_parents'] as $parent_name_raw ) {
                        $parent_name = sanitize_text_field( wp_unslash( $parent_name_raw ) );
                        if ( '' === $parent_name ) {
                            continue;
                        }
                        $new_parent_values[] = $parent_name;
                        $exist = term_exists( $parent_name, $this->taxonomy );
                        if ( $exist ) {
                            $parent_id = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                        } else {
                            $created   = wp_insert_term( $parent_name, $this->taxonomy );
                            $parent_id = ! is_wp_error( $created ) && isset( $created['term_id'] ) ? intval( $created['term_id'] ) : 0;
                        }
                        if ( $parent_id ) {
                            $special_terms_to_set[] = $parent_id;
                            $clinic_added_term_ids[] = $parent_id;
                        }
                    }
                }

                if ( ! empty( $_POST['mgm_specialty_others'] ) && is_array( $_POST['mgm_specialty_others'] ) ) {
                    foreach ( $_POST['mgm_specialty_others'] as $oth ) {
                        $oth = sanitize_text_field( wp_unslash( $oth ) );
                        if ( '' === $oth ) {
                            continue;
                        }
                        $other_specialty_values[] = $oth;
                        $exist = term_exists( $oth, $this->taxonomy );
                        if ( $exist ) {
                            $special_terms_to_set[] = is_array( $exist ) ? intval( $exist['term_id'] ) : intval( $exist );
                        } else {
                            $created = wp_insert_term( $oth, $this->taxonomy );
                            if ( ! is_wp_error( $created ) && isset( $created['term_id'] ) ) {
                                $special_terms_to_set[] = intval( $created['term_id'] );
                            }
                        }
                    }
                }

                $special_terms_to_set = array_values( array_unique( array_map( 'intval', $special_terms_to_set ) ) );
                if ( count( $special_terms_to_set ) > self::MAX_SPECIALTIES_PER_CLINIC ) {
                    $special_terms_to_set = array_slice( $special_terms_to_set, 0, self::MAX_SPECIALTIES_PER_CLINIC );
                    $warnings[] = sprintf(
                        esc_html__( 'You selected more than %d specialties. Only the first %d were saved for this clinic. Please edit the clinic in the dashboard to refine the list.', 'mgm-manager-enhanced' ),
                        self::MAX_SPECIALTIES_PER_CLINIC,
                        self::MAX_SPECIALTIES_PER_CLINIC
                    );
                }
            }

            $sticky['selected_specialties'] = $selected_specialties;
            $sticky['new_parents']          = $new_parent_values;
            $sticky['other_specialties']    = $other_specialty_values;

            if ( ! empty( $name_config['enabled'] ) && ! empty( $name_config['required'] ) && '' === $name ) {
                $label = ! empty( $name_config['label'] ) ? $name_config['label'] : __( 'Clinic name', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $phone_config['enabled'] ) && ! empty( $phone_config['required'] ) && '' === $phone ) {
                $label = ! empty( $phone_config['label'] ) ? $phone_config['label'] : __( 'Phone', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $website_config['enabled'] ) && ! empty( $website_config['required'] ) ) {
                if ( '' === $website ) {
                    $label = ! empty( $website_config['label'] ) ? $website_config['label'] : __( 'Website', 'mgm-manager-enhanced' );
                    $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
                }
            }

            if ( ! empty( $short_config['enabled'] ) && ! empty( $short_config['required'] ) && '' === $short ) {
                $label = ! empty( $short_config['label'] ) ? $short_config['label'] : __( 'Short description', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $locations_config['enabled'] ) && ! empty( $locations_config['required'] ) ) {
                $filled_locations = array_filter( $locations );
                if ( empty( $filled_locations ) ) {
                    $heading = ! empty( $locations_config['heading'] ) ? $locations_config['heading'] : __( 'Locations', 'mgm-manager-enhanced' );
                    $errors[] = sprintf( __( 'Please add at least one entry to "%s".', 'mgm-manager-enhanced' ), $heading );
                }
            }

            if ( ! empty( $specialties_config['enabled'] ) && ! empty( $specialties_config['required'] ) && empty( $special_terms_to_set ) ) {
                $heading = ! empty( $specialties_config['heading'] ) ? $specialties_config['heading'] : __( 'Specialties', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please choose an option for "%s".', 'mgm-manager-enhanced' ), $heading );
            }

            $logo_uploaded = isset( $_FILES['mgm_logo'] ) && ! empty( $_FILES['mgm_logo']['name'] );
            if ( ! empty( $logo_config['enabled'] ) && ! empty( $logo_config['required'] ) && ! $logo_uploaded ) {
                $label = ! empty( $logo_config['label'] ) ? wp_strip_all_tags( $logo_config['label'] ) : __( 'Logo upload', 'mgm-manager-enhanced' );
                $errors[] = sprintf( __( 'Please upload a file for "%s".', 'mgm-manager-enhanced' ), $label );
            }

            if ( ! empty( $custom_fields ) ) {
                foreach ( $custom_fields as $field ) {
                    if ( empty( $field['key'] ) ) {
                        continue;
                    }
                    $field_key  = $field['key'];
                    $input_name = 'mgm_custom_' . $field_key;
                    $raw_value  = isset( $_POST[ $input_name ] ) ? wp_unslash( $_POST[ $input_name ] ) : '';
                    if ( is_array( $raw_value ) ) {
                        $raw_value = '';
                    }

                    $value = '';
                    $type  = isset( $field['type'] ) ? $field['type'] : 'text';
                    switch ( $type ) {
                        case 'email':
                            $value = sanitize_email( $raw_value );
                            break;
                        case 'url':
                            $value = esc_url_raw( $raw_value );
                            break;
                        case 'textarea':
                            $value = sanitize_textarea_field( $raw_value );
                            break;
                        case 'tel':
                        case 'text':
                        default:
                            $value = sanitize_text_field( $raw_value );
                            break;
                    }

                    if ( 'select' === $type ) {
                        $value   = sanitize_text_field( $raw_value );
                        $allowed = [];
                        if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                            $allowed = array_map( 'strval', $field['options'] );
                        }
                        if ( '' !== $value && ! in_array( $value, $allowed, true ) ) {
                            $value = '';
                        }
                    }

                    $label_text = ! empty( $field['label'] ) ? $field['label'] : ucfirst( str_replace( '_', ' ', $field_key ) );

                    if ( ! empty( $field['required'] ) && '' === $value ) {
                        $errors[] = sprintf( __( 'Please complete the "%s" field.', 'mgm-manager-enhanced' ), $label_text );
                    }

                    $custom_submission[ $field_key ] = $value;
                    $sticky['custom'][ $field_key ] = $value;
                }
            }

            if ( empty( $errors ) ) {
                $postarr = [
                    'post_title'  => wp_strip_all_tags( $name ),
                    'post_status' => 'draft',
                    'post_type'   => $this->clinic_cpt,
                ];
                $post_id = wp_insert_post( $postarr );
                if ( $post_id && ! is_wp_error( $post_id ) ) {
                    $success = true;
                    if ( ! empty( $locations_config['enabled'] ) ) {
                        update_post_meta( $post_id, '_mgm_locations', $locations );
                    } else {
                        delete_post_meta( $post_id, '_mgm_locations' );
                    }

                    if ( ! empty( $phone_config['enabled'] ) ) {
                        if ( '' !== $phone ) {
                            update_post_meta( $post_id, '_mgm_phone', sanitize_text_field( $phone ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_phone' );
                        }
                    }

                    if ( ! empty( $website_config['enabled'] ) ) {
                        if ( '' !== $website ) {
                            update_post_meta( $post_id, '_mgm_website', esc_url_raw( $website ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_website' );
                        }
                    }

                    if ( ! empty( $short_config['enabled'] ) ) {
                        if ( '' !== $short ) {
                            update_post_meta( $post_id, '_mgm_short_description', sanitize_textarea_field( $short ) );
                        } else {
                            delete_post_meta( $post_id, '_mgm_short_description' );
                        }
                    }
                    if ( ! empty( $custom_submission ) ) {
                        update_post_meta( $post_id, '_mgm_custom_apply_fields', $custom_submission );
                    }

                    if ( ! empty( $special_terms_to_set ) ) {
                        $final_terms = $this->enforce_clinic_specialty_limit( $special_terms_to_set );
                        wp_set_post_terms( $post_id, $final_terms, $this->taxonomy );
                    }

                    if ( ! empty( $logo_config['enabled'] ) && $logo_uploaded ) {
                        $file = $_FILES['mgm_logo'];
                        $allowed_types = [ 'image/jpeg', 'image/jpg', 'image/png', 'image/webp' ];
                        if ( (int) $file['size'] <= 3 * 1024 * 1024 && in_array( $file['type'], $allowed_types, true ) ) {
                            if ( ! function_exists( 'wp_handle_upload' ) ) {
                                require_once ABSPATH . 'wp-admin/includes/file.php';
                                require_once ABSPATH . 'wp-admin/includes/image.php';
                                require_once ABSPATH . 'wp-admin/includes/media.php';
                            }
                            $upload = wp_handle_upload( $file, [ 'test_form' => false ] );
                            if ( isset( $upload['file'] ) ) {
                                $filetype = wp_check_filetype( $upload['file'] );
                                $attach   = [
                                    'post_mime_type' => $filetype['type'],
                                    'post_title'     => sanitize_file_name( basename( $upload['file'] ) ),
                                    'post_status'    => 'inherit',
                                ];
                                $aid = wp_insert_attachment( $attach, $upload['file'], $post_id );
                                if ( ! is_wp_error( $aid ) ) {
                                    $meta = wp_generate_attachment_metadata( $aid, $upload['file'] );
                                    wp_update_attachment_metadata( $aid, $meta );
                                    set_post_thumbnail( $post_id, $aid );
                                }
                            }
                        } else {
                            $success = false;
                            $errors[] = __( 'Invalid logo. Allowed JPG/PNG/WEBP and max 3MB.', 'mgm-manager-enhanced' );
                        }
                    }

                    $doctor_ids      = [];
                    $clinic_term_ids = array_values( array_unique( array_map( 'intval', $special_terms_to_set ) ) );
                    $clinic_term_ids = $this->enforce_clinic_specialty_limit( $clinic_term_ids );

                    if ( ! empty( $doctors_config['enabled'] ) && ! empty( $_POST['mgm_doctor_name'] ) && is_array( $_POST['mgm_doctor_name'] ) ) {
                        $names  = $_POST['mgm_doctor_name'];
                        $emails = $_POST['mgm_doctor_email'] ?? [];
                        $phones = $_POST['mgm_doctor_phone'] ?? [];
                        $descs  = $_POST['mgm_doctor_description'] ?? [];

                        foreach ( $names as $i => $dname_raw ) {
                            $dname  = sanitize_text_field( wp_unslash( $dname_raw ) );
                            $demail = isset( $emails[ $i ] ) ? sanitize_email( wp_unslash( $emails[ $i ] ) ) : '';
                            $dphone = isset( $phones[ $i ] ) ? sanitize_text_field( wp_unslash( $phones[ $i ] ) ) : '';
                            $ddesc  = isset( $descs[ $i ] ) ? sanitize_textarea_field( wp_unslash( $descs[ $i ] ) ) : '';

                            if ( '' === $dname && '' === $demail && '' === $dphone && '' === $ddesc ) {
                                continue;
                            }

                            $doc_post = [
                                'post_title'  => $dname ? wp_strip_all_tags( $dname ) : __( 'Unnamed Doctor', 'mgm-manager-enhanced' ),
                                'post_status' => 'draft',
                                'post_type'   => $this->doctor_cpt,
                            ];
                            $doc_id = wp_insert_post( $doc_post );
                            if ( $doc_id && ! is_wp_error( $doc_id ) ) {
                                update_post_meta( $doc_id, '_mgm_clinic_ids', [ $post_id ] );
                                update_post_meta( $doc_id, '_mgm_clinic', get_the_title( $post_id ) );
                                update_post_meta( $doc_id, '_mgm_added_by_clinic', $post_id );

                                if ( $dphone ) {
                                    update_post_meta( $doc_id, '_mgm_phone', sanitize_text_field( $dphone ) );
                                }
                                if ( $demail ) {
                                    update_post_meta( $doc_id, '_mgm_email', $demail );
                                }
                                if ( $ddesc ) {
                                    update_post_meta( $doc_id, '_mgm_description', $ddesc );
                                }

                                if ( ! empty( $_FILES[ 'mgm_doctor_photo_' . $i ]['name'] ) ) {
                                    $doc_file = $_FILES[ 'mgm_doctor_photo_' . $i ];
                                    if ( $doc_file['size'] <= 3 * 1024 * 1024 && strpos( $doc_file['type'], 'image' ) !== false ) {
                                        if ( ! function_exists( 'wp_handle_upload' ) ) {
                                            require_once ABSPATH . 'wp-admin/includes/file.php';
                                            require_once ABSPATH . 'wp-admin/includes/image.php';
                                            require_once ABSPATH . 'wp-admin/includes/media.php';
                                        }
                                        $doc_upload = wp_handle_upload( $doc_file, [ 'test_form' => false ] );
                                        if ( isset( $doc_upload['file'] ) ) {
                                            $filetype = wp_check_filetype( $doc_upload['file'] );
                                            $attach   = [
                                                'post_mime_type' => $filetype['type'],
                                                'post_title'     => sanitize_file_name( basename( $doc_upload['file'] ) ),
                                                'post_status'    => 'inherit',
                                            ];
                                            $aid = wp_insert_attachment( $attach, $doc_upload['file'], $doc_id );
                                            if ( ! is_wp_error( $aid ) ) {
                                                $meta = wp_generate_attachment_metadata( $aid, $doc_upload['file'] );
                                                wp_update_attachment_metadata( $aid, $meta );
                                                set_post_thumbnail( $doc_id, $aid );
                                            }
                                        }
                                    }
                                }

                                $doctor_ids[] = $doc_id;
                            }
                        }
                    }

                    if ( ! empty( $doctor_ids ) ) {
                        $existing = get_post_meta( $post_id, '_mgm_doctor_ids', true );
                        if ( ! is_array( $existing ) ) {
                            $existing = [];
                        }
                        $merged = array_values( array_unique( array_merge( $existing, $doctor_ids ) ) );
                        update_post_meta( $post_id, '_mgm_doctor_ids', $merged );
                    }

                    if ( ! empty( $clinic_added_term_ids ) ) {
                        $merged_terms       = array_values( array_unique( array_merge( $clinic_term_ids, $clinic_added_term_ids ) ) );
                        $final_clinic_terms = $this->enforce_clinic_specialty_limit( $merged_terms );
                        if ( count( $merged_terms ) > count( $final_clinic_terms ) ) {
                            $warnings[] = sprintf(
                                esc_html__( 'More than %d specialties were detected across the clinic and its doctors. Only the first %d specialties were saved for this clinic. Edit the clinic in the dashboard to adjust specialties.', 'mgm-manager-enhanced' ),
                                self::MAX_SPECIALTIES_PER_CLINIC,
                                self::MAX_SPECIALTIES_PER_CLINIC
                            );
                        }
                        wp_set_post_terms( $post_id, $final_clinic_terms, $this->taxonomy );
                    }

                    if ( $website ) {
                        $search_identifier = $website;
                        $existing_clinics = get_posts( [
                            'post_type'      => $this->clinic_cpt,
                            'post_status'    => 'any',
                            'meta_query'     => [
                                [
                                    'key'   => '_mgm_website',
                                    'value' => $website,
                                ],
                            ],
                            'posts_per_page' => 1,
                            'fields'         => 'ids',
                        ] );
                        if ( empty( $existing_clinics ) ) {
                            $is_first_time_provider = true;
                        }
                    } elseif ( $phone ) {
                        $search_identifier = $phone;
                        $existing_clinics = get_posts( [
                            'post_type'      => $this->clinic_cpt,
                            'post_status'    => 'any',
                            'meta_query'     => [
                                [
                                    'key'   => '_mgm_phone',
                                    'value' => $phone,
                                ],
                            ],
                            'posts_per_page' => 1,
                            'fields'         => 'ids',
                        ] );
                        if ( empty( $existing_clinics ) ) {
                            $is_first_time_provider = true;
                        }
                    } else {
                        $found_email = false;
                        if ( ! empty( $_POST['mgm_doctor_email'] ) && is_array( $_POST['mgm_doctor_email'] ) ) {
                            foreach ( $_POST['mgm_doctor_email'] as $em ) {
                                $em = sanitize_email( wp_unslash( $em ) );
                                if ( $em ) {
                                    $search_identifier = $em;
                                    $existing_docs     = get_posts( [
                                        'post_type'      => $this->doctor_cpt,
                                        'post_status'    => 'any',
                                        'meta_query'     => [
                                            [
                                                'key'   => '_mgm_email',
                                                'value' => $em,
                                            ],
                                        ],
                                        'posts_per_page' => 1,
                                        'fields'         => 'ids',
                                    ] );
                                    if ( empty( $existing_docs ) ) {
                                        $is_first_time_provider = true;
                                    }
                                    $found_email = true;
                                    break;
                                }
                            }
                        }
                        if ( ! $found_email ) {
                            $total_clinics   = wp_count_posts( $this->clinic_cpt );
                            $published_count = isset( $total_clinics->publish ) ? intval( $total_clinics->publish ) : 0;
                            if ( 0 === $published_count ) {
                                $is_first_time_provider = true;
                            }
                        }
                    }

                    wp_mail( get_option( 'admin_email' ), __( 'New Clinic Application', 'mgm-manager-enhanced' ), sprintf( __( 'A new clinic application was submitted: %s', 'mgm-manager-enhanced' ), $name ) );

                    if ( $success ) {
                        $success_text      = $this->get_setting( 'clinic_apply_success' );
                        $toast_text        = $this->get_setting( 'clinic_apply_toast' );
                        $overlay_heading   = $toast_text ? $toast_text : __( 'Application received!', 'mgm-manager-enhanced' );
                        $overlay_body      = $success_text;
                        $overlay_heading_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'mgm-apply-success-heading-' ) : uniqid( 'mgm-apply-success-heading-' );
                        $overlay_copy_id    = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'mgm-apply-success-copy-' ) : uniqid( 'mgm-apply-success-copy-' );

                        ob_start();
                        ?>
                        <div class="mgm-success-overlay" id="mgm-apply-success-overlay" role="dialog" aria-modal="true" aria-live="assertive" aria-hidden="true" aria-labelledby="<?php echo esc_attr( $overlay_heading_id ); ?>" aria-describedby="<?php echo esc_attr( $overlay_copy_id ); ?>" tabindex="-1">
                            <div class="mgm-success-panel">
                                <div class="mgm-success-panel-icon" aria-hidden="true">✔</div>
                                <h3 id="<?php echo esc_attr( $overlay_heading_id ); ?>"><?php echo esc_html( $overlay_heading ); ?></h3>
                                <div class="mgm-success-panel-copy" id="<?php echo esc_attr( $overlay_copy_id ); ?>"><?php echo wp_kses_post( wpautop( $overlay_body ) ); ?></div>
                                <div class="mgm-success-close"><button type="button" data-overlay-close="1"><?php esc_html_e( 'Close', 'mgm-manager-enhanced' ); ?></button></div>
                            </div>
                        </div>
                        <script>
                        (function(){
                            var overlay = document.getElementById('mgm-apply-success-overlay');
                            if(!overlay){return;}
                            var closeBtn = overlay.querySelector('[data-overlay-close]');
                            var previousActive = document.activeElement;
                            var timer = null;

                            function trapTabKey(event){
                                if(event.key !== 'Tab'){ return; }
                                var focusableSelectors = 'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
                                var focusables = overlay.querySelectorAll(focusableSelectors);
                                if(!focusables.length){
                                    event.preventDefault();
                                    overlay.focus();
                                    return;
                                }
                                var first = focusables[0];
                                var last = focusables[focusables.length - 1];
                                if(event.shiftKey){
                                    if(document.activeElement === first || document.activeElement === overlay){
                                        event.preventDefault();
                                        last.focus();
                                    }
                                } else if(document.activeElement === last){
                                    event.preventDefault();
                                    first.focus();
                                }
                            }

                            function restoreFocus(){
                                if(previousActive && typeof previousActive.focus === 'function'){
                                    previousActive.focus();
                                }
                            }

                            function hideOverlay(){
                                if(!overlay || overlay.classList.contains('is-hiding')){
                                    return;
                                }
                                if(timer){
                                    clearTimeout(timer);
                                    timer = null;
                                }
                                overlay.classList.add('is-hiding');
                                overlay.setAttribute('aria-hidden', 'true');
                                document.body.classList.remove('mgm-overlay-open');
                                document.removeEventListener('keydown', escHandler);
                                overlay.removeEventListener('keydown', trapTabKey);
                                setTimeout(function(){
                                    var overlayRef = overlay;
                                    overlay = null;
                                    if(overlayRef && overlayRef.parentNode){
                                        overlayRef.parentNode.removeChild(overlayRef);
                                    }
                                    restoreFocus();
                                }, 380);
                            }

                            function escHandler(e){
                                if(e.key === 'Escape'){
                                    e.preventDefault();
                                    hideOverlay();
                                }
                            }

                            document.body.classList.add('mgm-overlay-open');
                            overlay.setAttribute('aria-hidden', 'false');
                            overlay.addEventListener('keydown', trapTabKey);
                            document.addEventListener('keydown', escHandler);
                            requestAnimationFrame(function(){
                                overlay.classList.add('is-visible');
                                setTimeout(function(){
                                    if(closeBtn){
                                        closeBtn.focus();
                                    } else {
                                        overlay.focus();
                                    }
                                }, 60);
                            });
                            timer = setTimeout(hideOverlay, 5000);
                            if(closeBtn){
                                closeBtn.addEventListener('click', function(e){ e.preventDefault(); hideOverlay(); });
                            }
                            overlay.addEventListener('click', function(e){ if(e.target === overlay){ hideOverlay(); } });
                        })();
                        </script>
                        <?php
                        $overlay_markup = ob_get_clean();

                        $sticky = [
                            'name'                 => '',
                            'phone'                => '',
                            'website'              => '',
                            'short'                => '',
                            'locations'            => [],
                            'selected_specialties' => [],
                            'new_parents'          => [],
                            'other_specialties'    => [],
                            'custom'               => [],
                        ];
                    // Default success message
                    if ( empty( $msg ) ) {
                        $success_text = $this->get_setting( 'clinic_apply_success' );
                        $msg = '<div style="padding:12px;background:#e9f7ef;color:#0a5a3b;border-radius:6px;">' . esc_html( $success_text ) . '</div>';
                    }

                    if ( $success ) {
                        $toast_message = esc_html( $this->get_setting( 'clinic_apply_toast' ) );
                        $msg .= '<style id="mgm-apply-toast-style">.mgm-apply-toast{position:fixed;bottom:24px;right:24px;z-index:99999;min-width:260px;max-width:320px;padding:16px 18px;border-radius:12px;background:rgba(32,178,170,0.92);color:#fff;font-weight:600;box-shadow:0 18px 45px rgba(16,39,58,0.25);opacity:0;transform:translateY(20px);transition:opacity .35s ease, transform .35s ease;}@media(max-width:599px){.mgm-apply-toast{left:16px;right:16px;bottom:16px;}}.mgm-apply-toast.is-visible{opacity:1;transform:translateY(0);}.mgm-apply-toast.is-hiding{opacity:0;transform:translateY(20px);}</style>';
                        $msg .= '<div class="mgm-apply-toast" id="mgm-apply-toast" role="alert" aria-live="assertive">' . $toast_message . '</div>';
                        $msg .= '<script>(function(){var toast=document.getElementById("mgm-apply-toast");if(!toast){return;}requestAnimationFrame(function(){toast.classList.add("is-visible");});setTimeout(function(){toast.classList.add("is-hiding");},3200);toast.addEventListener("transitionend",function(){if(toast.parentNode&&toast.classList.contains("is-hiding")){toast.parentNode.removeChild(toast);}});})();</script>';
                    }

                    if ( $is_first_time_provider ) {
                        $dismiss_key = md5( $post_id . '|' . $search_identifier );
                        $tutorial_html = '
                        <div id="mgm-first-time-tutorial-overlay" style="display:none;position:fixed;inset:0;z-index:99998;background:rgba(0,0,0,0.45);align-items:center;justify-content:center;padding:20px;">
                            <div role="dialog" aria-modal="true" aria-labelledby="mgm-tut-title" style="max-width:720px;width:100%;background:#fff;border-radius:10px;padding:20px;box-shadow:0 20px 40px rgba(16,24,32,0.3);">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
                                    <h3 id="mgm-tut-title" style="margin:0;color:' . esc_attr( $this->accent ) . ';font-size:20px;">' . esc_html__( 'Welcome to MGM — next steps', 'mgm-manager-enhanced' ) . '</h3>
                                    <button id="mgm-tut-close" aria-label="' . esc_attr__( 'Close tutorial', 'mgm-manager-enhanced' ) . '" style="background:transparent;border:none;font-size:20px;color:#9aa4b2;cursor:pointer;">&times;</button>
                                </div>
                                <div style="margin-top:12px;color:#42515a;font-size:15px;line-height:1.45;">
                                    <ol style="padding-left:18px;margin:0 0 12px 0;">
                                        <li><strong>' . esc_html__( 'What happens next', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'Our team will review your application within a few business days. We may contact you for verification or additional details.', 'mgm-manager-enhanced' ) . '</li>
                                        <li><strong>' . esc_html__( 'Edit your listing', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'You can edit clinic and doctor details from the WordPress dashboard after your listing is approved. If you are not yet a site user, we will reach out with instructions.', 'mgm-manager-enhanced' ) . '</li>
                                        <li><strong>' . esc_html__( 'Tips to make your listing stand out', 'mgm-manager-enhanced' ) . ':</strong> ' . esc_html__( 'Add a clear logo/photo, concise specialty labels, and a short description focused on services offered.', 'mgm-manager-enhanced' ) . '</li>
                                    </ol>
                                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:8px;">
                                        <a href="' . esc_url( add_query_arg( [], home_url( '/' ) ) ) . '" style="background:' . esc_attr( $this->accent ) . ';color:#fff;padding:10px 14px;border-radius:8px;font-weight:700;text-decoration:none;">' . esc_html__( 'Return to site', 'mgm-manager-enhanced' ) . '</a>
                                        <button id="mgm-tut-gotit" style="background:transparent;border:1px solid ' . esc_attr( $this->accent ) . ';color:' . esc_attr( $this->accent ) . ';padding:10px 14px;border-radius:8px;font-weight:700;cursor:pointer;">' . esc_html__( 'Got it', 'mgm-manager-enhanced' ) . '</button>
                                    </div>
                                    <p style="margin-top:10px;color:#6b7785;font-size:13px;">' . esc_html__( 'If you have any questions, reply to the confirmation email or contact the site admin.', 'mgm-manager-enhanced' ) . '</p>
                                </div>
                            </div>
                        </div>';

                        $tutorial_html .= '
                        <script>
                        (function(){
                            try {
                                var overlay = document.getElementById("mgm-first-time-tutorial-overlay");
                                if (!overlay) return;
                                var key = "mgm_tutorial_dismissed_' . esc_js( $dismiss_key ) . '";
                                if (sessionStorage && sessionStorage.getItem(key)) {
                                    return;
                                }
                                overlay.style.display = "flex";
                                var closeBtn = document.getElementById("mgm-tut-close");
                                var gotIt  = document.getElementById("mgm-tut-gotit");
                                function dismiss(){
                                    overlay.style.display = "none";
                                    try { if (sessionStorage) sessionStorage.setItem(key, "1"); } catch(e){}
                                }
                                if (closeBtn) closeBtn.addEventListener("click", function(e){ e.preventDefault(); dismiss(); });
                                if (gotIt) gotIt.addEventListener("click", function(e){ e.preventDefault(); dismiss(); });
                                overlay.addEventListener("click", function(e){ if (e.target === overlay) dismiss(); });
                                document.addEventListener("keydown", function(ev){ if (ev.key === "Escape") dismiss(); });
                            } catch (err) { if (window.console && console.log) console.log(err); }
                        })();
                        </script>';
                    }
                } else {
                    $errors[] = __( 'Error creating application. Please try again later.', 'mgm-manager-enhanced' );
                }
            }
        }

        $parents = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false, 'parent' => 0, 'orderby' => 'name' ] );

        $submit_label = $this->get_setting( 'clinic_apply_submit_label' );

        if ( $success ) {
            $success_text = $this->get_setting( 'clinic_apply_success' );
            if ( '' !== $success_text ) {
                $msg .= '<div class="mgm-alert mgm-alert--success">' . wp_kses_post( wpautop( $success_text ) ) . '</div>';
            }
        }

        if ( ! empty( $errors ) ) {
            $msg .= '<div class="mgm-alert mgm-alert--error"><strong>' . esc_html__( 'Please fix the items below and try again.', 'mgm-manager-enhanced' ) . '</strong><ul>';
            foreach ( $errors as $error ) {
                $msg .= '<li>' . esc_html( $error ) . '</li>';
            }
            $msg .= '</ul></div>';
        }

        if ( ! empty( $warnings ) ) {
            foreach ( $warnings as $warning ) {
                $msg .= '<div class="mgm-alert mgm-alert--warning">' . esc_html( $warning ) . '</div>';
            }
        }

        if ( $tutorial_html ) {
            $msg .= $tutorial_html;
        }

        $contact_field_count = 0;
        if ( ! empty( $phone_config['enabled'] ) ) {
            $contact_field_count++;
        }
        if ( ! empty( $website_config['enabled'] ) ) {
            $contact_field_count++;
        }
        $contact_half_class = $contact_field_count > 1 ? ' mgm-form-field--half' : '';

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'clinic_apply_heading' ) ); ?></h2>
            <?php
            $apply_intro = $this->get_setting( 'clinic_apply_intro' );
            if ( ! empty( $apply_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $apply_intro ) ) . '</div>';
            }
            echo $msg;
            ?>

            <form method="post" enctype="multipart/form-data" class="mgm-apply-form">
                <?php wp_nonce_field( self::NONCE_CLINIC_APPLY_ACTION, 'mgm_clinic_apply_nonce' ); ?>

                <div class="mgm-form-grid">
                    <?php if ( ! empty( $name_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field">
                            <label class="mgm-form-label" for="mgm_clinic_name">
                                <?php echo esc_html( $name_config['label'] ); ?><?php if ( ! empty( $name_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="text" class="mgm-input" id="mgm_clinic_name" name="mgm_clinic_name" value="<?php echo esc_attr( $sticky['name'] ); ?>"<?php echo ! empty( $name_config['placeholder'] ) ? ' placeholder="' . esc_attr( $name_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $name_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $name_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $name_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( ! empty( $phone_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field<?php echo $contact_half_class; ?>">
                            <label class="mgm-form-label" for="mgm_phone">
                                <?php echo esc_html( $phone_config['label'] ); ?><?php if ( ! empty( $phone_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="text" class="mgm-input" id="mgm_phone" name="mgm_phone" value="<?php echo esc_attr( $sticky['phone'] ); ?>"<?php echo ! empty( $phone_config['placeholder'] ) ? ' placeholder="' . esc_attr( $phone_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $phone_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $phone_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $phone_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ( ! empty( $website_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field<?php echo $contact_half_class; ?>">
                            <label class="mgm-form-label" for="mgm_website">
                                <?php echo esc_html( $website_config['label'] ); ?><?php if ( ! empty( $website_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="url" class="mgm-input" id="mgm_website" name="mgm_website" value="<?php echo esc_attr( $sticky['website'] ); ?>"<?php echo ! empty( $website_config['placeholder'] ) ? ' placeholder="' . esc_attr( $website_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $website_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $website_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $website_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ( ! empty( $specialties_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $specialties_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $specialties_config['heading'] ); ?><?php if ( ! empty( $specialties_config['required'] ) ) : ?><span aria-hidden="true"> *</span><?php endif; ?></h3><?php endif; ?>
                    <?php if ( ! empty( $specialties_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $specialties_config['description'] ); ?></p><?php endif; ?>
                    <?php if ( ! empty( $specialties_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $specialties_config['helper'] ); ?></p><?php endif; ?>
                    <div class="mgm-specialty-grid">
                        <?php if ( ! is_wp_error( $parents ) ) : ?>
                            <?php foreach ( $parents as $p ) :
                                $children = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => false, 'parent' => $p->term_id, 'orderby' => 'name' ] );
                                $is_checked = in_array( $p->term_id, $sticky['selected_specialties'], true );
                                $child_style = $is_checked ? '' : ' style="display:none;"';
                                ?>
                                <div class="mgm-specialty-parent">
                                    <label>
                                        <input type="checkbox" name="mgm_specialties[]" value="<?php echo esc_attr( $p->term_id ); ?>" <?php checked( $is_checked, true ); ?> data-is-parent="1">
                                        <span><?php echo esc_html( $p->name ); ?></span>
                                    </label>
                                    <div class="mgm-specialty-children mgm-children-container-<?php echo esc_attr( $p->term_id ); ?>"<?php echo $child_style; ?>>
                                        <?php if ( ! is_wp_error( $children ) && ! empty( $children ) ) : ?>
                                            <?php foreach ( $children as $ch ) : ?>
                                                <label>
                                                    <input type="checkbox" name="mgm_specialties[]" value="<?php echo esc_attr( $ch->term_id ); ?>" <?php checked( in_array( $ch->term_id, $sticky['selected_specialties'], true ), true ); ?>>
                                                    <span><?php echo esc_html( $ch->name ); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php else : ?>
                                            <div class="mgm-form-note"><?php esc_html_e( 'No registered sub-specialties.', 'mgm-manager-enhanced' ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mgm-clinic-new-specialties">
                        <?php if ( ! empty( $sticky['new_parents'] ) ) : ?>
                            <?php foreach ( $sticky['new_parents'] as $parent_name ) : ?>
                                <div class="mgm-new-special-block">
                                    <input type="text" class="mgm-input" name="mgm_specialty_new_parents[]" value="<?php echo esc_attr( $parent_name ); ?>"<?php echo ! empty( $specialties_config['new_placeholder'] ) ? ' placeholder="' . esc_attr( $specialties_config['new_placeholder'] ) . '"' : ''; ?>>
                                    <button type="button" class="button mgm-remove-spec"><?php esc_html_e( 'Remove', 'mgm-manager-enhanced' ); ?></button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="button mgm-btn-small" data-clinic-specialty-new-add="1">＋ <?php echo esc_html( $specialties_config['add_button'] ); ?></button>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $locations_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $locations_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $locations_config['heading'] ); ?><?php if ( ! empty( $locations_config['required'] ) ) : ?><span aria-hidden="true"> *</span><?php endif; ?></h3><?php endif; ?>
                    <?php if ( ! empty( $locations_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $locations_config['description'] ); ?></p><?php endif; ?>
                    <?php if ( ! empty( $locations_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $locations_config['helper'] ); ?></p><?php endif; ?>
                    <div class="mgm-location-list" id="mgm-apply-locations">
                        <?php
                        $location_values = ! empty( $sticky['locations'] ) ? $sticky['locations'] : [ '' ];
                        foreach ( $location_values as $index => $value ) :
                            ?>
                            <div class="mgm-location-row">
                                <input type="text" class="mgm-input" name="mgm_locations[]" value="<?php echo esc_attr( $value ); ?>"<?php echo ! empty( $locations_config['placeholder'] ) ? ' placeholder="' . esc_attr( $locations_config['placeholder'] ) . '"' : ''; ?>>
                                <button type="button" class="mgm-remove-location" data-remove-location><?php esc_html_e( 'Remove', 'mgm-manager-enhanced' ); ?></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="button mgm-btn-small mgm-add-location" data-add-location>＋ <?php echo esc_html( $locations_config['add_button'] ); ?></button>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $short_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $short_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $short_config['heading'] ); ?></h3><?php endif; ?>
                    <div class="mgm-form-field">
                        <label class="mgm-form-label" for="mgm_short_description">
                            <?php echo esc_html( $short_config['label'] ); ?><?php if ( ! empty( $short_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                        </label>
                        <textarea class="mgm-textarea" id="mgm_short_description" name="mgm_short_description" rows="4"<?php echo ! empty( $short_config['placeholder'] ) ? ' placeholder="' . esc_attr( $short_config['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $short_config['required'] ) ? ' required aria-required="true"' : ''; ?>><?php echo esc_textarea( $sticky['short'] ); ?></textarea>
                        <?php if ( ! empty( $short_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $short_config['helper'] ); ?></p><?php endif; ?>
                    </div>
                    <?php if ( ! empty( $logo_config['enabled'] ) ) : ?>
                        <div class="mgm-form-field">
                            <label class="mgm-form-label" for="mgm_logo">
                                <?php echo esc_html( wp_strip_all_tags( $logo_config['label'] ) ); ?><?php if ( ! empty( $logo_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <input type="file" id="mgm_logo" name="mgm_logo" accept="image/*"<?php echo ! empty( $logo_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                            <?php if ( ! empty( $logo_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $logo_config['helper'] ); ?></p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php elseif ( ! empty( $logo_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <div class="mgm-form-field">
                        <label class="mgm-form-label" for="mgm_logo">
                            <?php echo esc_html( wp_strip_all_tags( $logo_config['label'] ) ); ?><?php if ( ! empty( $logo_config['required'] ) ) : ?><span aria-hidden="true">*</span><?php endif; ?>
                        </label>
                        <input type="file" id="mgm_logo" name="mgm_logo" accept="image/*"<?php echo ! empty( $logo_config['required'] ) ? ' required aria-required="true"' : ''; ?>>
                        <?php if ( ! empty( $logo_config['helper'] ) ) : ?><p class="mgm-field-helper"><?php echo esc_html( $logo_config['helper'] ); ?></p><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ( ! empty( $custom_fields ) ) : ?>
                    <div class="mgm-fieldset">
                        <h3 class="mgm-fieldset-title"><?php esc_html_e( 'Additional information', 'mgm-manager-enhanced' ); ?></h3>
                        <div class="mgm-custom-field-grid">
                            <?php foreach ( $custom_fields as $field ) :
                                if ( empty( $field['key'] ) ) {
                                    continue;
                                }
                                $field_key   = $field['key'];
                                $field_id    = 'mgm-custom-' . $field_key;
                                $field_name  = 'mgm_custom_' . $field_key;
                                $field_value = isset( $sticky['custom'][ $field_key ] ) ? $sticky['custom'][ $field_key ] : '';
                                $field_type  = isset( $field['type'] ) ? $field['type'] : 'text';
                                $field_classes = 'mgm-form-field';
                                if ( isset( $field['width'] ) && 'half' === $field['width'] ) {
                                    $field_classes .= ' mgm-form-field--half';
                                }
                                ?>
                                <div class="<?php echo esc_attr( $field_classes ); ?>">
                                    <label class="mgm-form-label" for="<?php echo esc_attr( $field_id ); ?>">
                                        <?php echo esc_html( $field['label'] ); ?><?php echo ! empty( $field['required'] ) ? ' <span aria-hidden="true">*</span>' : ''; ?>
                                    </label>
                                    <?php
                                    $required_attr = ! empty( $field['required'] ) ? ' required aria-required="true"' : '';
                                    $placeholder   = ! empty( $field['placeholder'] ) ? $field['placeholder'] : '';
                                    switch ( $field_type ) {
                                        case 'textarea':
                                            printf(
                                                '<textarea class="mgm-textarea" id="%1$s" name="%2$s"%3$s placeholder="%4$s">%5$s</textarea>',
                                                esc_attr( $field_id ),
                                                esc_attr( $field_name ),
                                                $required_attr,
                                                esc_attr( $placeholder ),
                                                esc_textarea( $field_value )
                                            );
                                            break;
                                        case 'select':
                                            echo '<select class="mgm-select-field" id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $field_name ) . '"' . $required_attr . '>';
                                            if ( $placeholder ) {
                                                echo '<option value="">' . esc_html( $placeholder ) . '</option>';
                                            }
                                            if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                                                foreach ( $field['options'] as $option ) {
                                                    printf(
                                                        '<option value="%1$s" %3$s>%2$s</option>',
                                                        esc_attr( $option ),
                                                        esc_html( $option ),
                                                        selected( $field_value, $option, false )
                                                    );
                                                }
                                            }
                                            echo '</select>';
                                            break;
                                        case 'email':
                                        case 'url':
                                        case 'tel':
                                        case 'text':
                                        default:
                                            $type_attr = in_array( $field_type, [ 'email', 'url', 'tel' ], true ) ? $field_type : 'text';
                                            printf(
                                                '<input type="%1$s" class="mgm-input" id="%2$s" name="%3$s" value="%4$s" placeholder="%5$s"%6$s>',
                                                esc_attr( $type_attr ),
                                                esc_attr( $field_id ),
                                                esc_attr( $field_name ),
                                                esc_attr( $field_value ),
                                                esc_attr( $placeholder ),
                                                $required_attr
                                            );
                                            break;
                                    }
                                    if ( ! empty( $field['helper'] ) ) {
                                        echo '<p class="mgm-field-helper">' . esc_html( $field['helper'] ) . '</p>';
                                    }
                                    ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( ! empty( $doctors_config['enabled'] ) ) : ?>
                <div class="mgm-fieldset">
                    <?php if ( ! empty( $doctors_config['heading'] ) ) : ?><h3 class="mgm-fieldset-title"><?php echo esc_html( $doctors_config['heading'] ); ?></h3><?php endif; ?>
                    <?php if ( ! empty( $doctors_config['description'] ) ) : ?><p class="mgm-fieldset-desc"><?php echo esc_html( $doctors_config['description'] ); ?></p><?php endif; ?>
                    <div id="mgm-doctor-blocks" style="display:flex;flex-direction:column;gap:12px;"></div>
                    <button id="mgm-add-doctor" type="button" class="button mgm-btn-small" style="background:<?php echo esc_attr( $this->accent ); ?>;color:#fff;border:none;padding:8px 10px;border-radius:6px;">
                        ＋ <?php echo esc_html( $doctors_config['add_button'] ); ?>
                    </button>
                </div>
                <?php endif; ?>

                <button type="submit" class="mgm-btn"><?php echo esc_html( $submit_label ); ?></button>
                <p><button type="submit" class="mgm-btn"><?php echo esc_html( $submit_label ); ?></button></p>
            </form>

            <?php echo $overlay_markup; ?>
        </div>

        <script>
        (function(){
            var specialtyPlaceholder = '<?php echo esc_js( $specialties_config['new_placeholder'] ); ?>';
            var locationPlaceholder = '<?php echo esc_js( $locations_config['placeholder'] ); ?>';
            function refreshLocationButtons(){
                var rows = document.querySelectorAll('#mgm-apply-locations .mgm-location-row');
                rows.forEach(function(row){
                    var removeBtn = row.querySelector('[data-remove-location]');
                    if (!removeBtn) { return; }
                    if (rows.length <= 1) {
                        removeBtn.style.display = 'none';
                        removeBtn.setAttribute('aria-disabled', 'true');
                    } else {
                        removeBtn.style.display = '';
                        removeBtn.removeAttribute('aria-disabled');
                    }
                });
            }

            document.addEventListener('click', function(e){
                if (!e.target) { return; }

                if ( e.target.matches('[data-clinic-specialty-new-add]') ) {
                    e.preventDefault();
                    var wrapper = document.querySelector('.mgm-clinic-new-specialties');
                    if (!wrapper) { return; }
                    var div = document.createElement('div');
                    div.className = 'mgm-new-special-block';
                    var placeholderAttr = specialtyPlaceholder ? ' placeholder="' + specialtyPlaceholder.replace(/"/g, '&quot;') + '"' : '';
                    div.innerHTML = '<input type="text" class="mgm-input" name="mgm_specialty_new_parents[]"' + placeholderAttr + '> <button type="button" class="button mgm-remove-spec"><?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?></button>';
                    wrapper.appendChild(div);
                    document.dispatchEvent(new Event('change'));
                }

                if ( e.target.classList && e.target.classList.contains('mgm-remove-spec') ) {
                    e.preventDefault();
                    var parent = e.target.closest('.mgm-new-special-block');
                    if ( parent ) {
                        parent.parentNode.removeChild(parent);
                    }
                    document.dispatchEvent(new Event('change'));
                }

                if ( e.target.matches('[data-add-location]') ) {
                    e.preventDefault();
                    var list = document.getElementById('mgm-apply-locations');
                    if (!list) { return; }
                    var row = document.createElement('div');
                    row.className = 'mgm-location-row';
                    var locPlaceholderAttr = locationPlaceholder ? ' placeholder="' + locationPlaceholder.replace(/"/g, '&quot;') + '"' : '';
                    row.innerHTML = '<input type="text" class="mgm-input" name="mgm_locations[]"' + locPlaceholderAttr + '> <button type="button" class="mgm-remove-location" data-remove-location><?php echo esc_js( __( 'Remove', 'mgm-manager-enhanced' ) ); ?></button>';
                    list.appendChild(row);
                    refreshLocationButtons();
                }

                if ( e.target.matches('[data-remove-location]') ) {
                    e.preventDefault();
                    var row = e.target.closest('.mgm-location-row');
                    if (row && row.parentNode) {
                        row.parentNode.removeChild(row);
                        refreshLocationButtons();
                    }
                }
            });

            document.addEventListener('change', function(e){
                var el = e.target;
                if (!el) { return; }
                if ( el.name === 'mgm_specialties[]' || el.name === 'mgm_specialty_others[]' || el.name === 'mgm_specialty_new_parents[]' ) {
                    document.dispatchEvent(new Event('change'));
                }
            });

            refreshLocationButtons();
        })();
        </script>
        <?php
        return ob_get_clean();
    }
    public function shortcode_clinic_directory( $atts ) {
        $atts = shortcode_atts( [ 'posts_per_page' => -1 ], $atts, 'mgm_find_clinic' );
        // Only show parent/top-level specialties for filter (to reduce clutter)
        $terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => true, 'parent' => 0, 'orderby' => 'name' ] );
        $args = [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        $clinics = get_posts( $args );

        // Prefer linking to "Find a Doctor List" page for filtering; fallback to "Find a Doctor"
        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );
        $apply_link = $this->get_clinic_apply_link();

        $uid = 'd_' . wp_generate_password(6, false, false);

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'clinic_directory_heading' ) ); ?></h2>
            <?php
            $clinic_intro = $this->get_setting( 'clinic_directory_intro' );
            if ( ! empty( $clinic_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $clinic_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                    <input class="mgm-clinic-search mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'clinic_directory_search_placeholder' ) ); ?>" />
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
                    <input class="mgm-clinic-search mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'clinic_directory_search_placeholder' ) ); ?>" style="flex:1;" />
                    <select class="mgm-clinic-specialty mgm-select">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'clinic_directory_all_specialties' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mgm-result-count" role="status" aria-live="polite"></div>

                <div class="mgm-clinic-list" id="mgm-clinics-grid">
                    <?php
                    if ( ! empty( $clinics ) ) :
                        foreach ( $clinics as $clinic ) :
                            $locations = get_post_meta( $clinic->ID, '_mgm_locations', true );
                            if ( ! is_array( $locations ) ) $locations = [];
                            $phone    = get_post_meta( $clinic->ID, '_mgm_phone', true );
                            $website  = get_post_meta( $clinic->ID, '_mgm_website', true );
                            $short    = get_post_meta( $clinic->ID, '_mgm_short_description', true );

                            $clinic_term_ids = wp_get_post_terms( $clinic->ID, $this->taxonomy, [ 'fields' => 'ids' ] );
                            if ( ! is_array( $clinic_term_ids ) ) $clinic_term_ids = [];

                            $doctor_spec_ids = [];
                            $doctor_ids = get_post_meta( $clinic->ID, '_mgm_doctor_ids', true );
                            if ( ! is_array( $doctor_ids ) ) $doctor_ids = [];
                            if ( ! empty( $doctor_ids ) ) {
                                foreach ( $doctor_ids as $did ) {
                                    $dids = wp_get_post_terms( intval( $did ), $this->taxonomy, [ 'fields' => 'ids' ] );
                                    if ( is_array( $dids ) ) $doctor_spec_ids = array_merge( $doctor_spec_ids, $dids );
                                }
                            }

                            $combined_specs = array_unique( array_filter( array_merge( $clinic_term_ids, $doctor_spec_ids ), 'intval' ) );
                            $specs_csv_ids = implode( ',', $combined_specs );

                            $spec_names = wp_get_post_terms( $clinic->ID, $this->taxonomy, [ 'fields' => 'names' ] );
                            $specs_csv_names = implode( ', ', $spec_names );

                            $search_text = strtolower( trim( $clinic->post_title . ' ' . implode( ' ', $locations ) . ' ' . $phone . ' ' . $specs_csv_names ) );

                            // small square logo - only produce inner html if thumbnail exists
                            $logo_inner = has_post_thumbnail( $clinic->ID ) ? get_the_post_thumbnail( $clinic->ID, 'mgm-clinic-small', ['style'=>'width:72px;height:72px;object-fit:cover;border-radius:8px;'] ) : '';

                            $clinic_slug = get_post_field( 'post_name', $clinic->ID );
                            // Link to doctor list page with clinic param to trigger filtering
                            $clinic_link = esc_url( add_query_arg( [ 'clinic' => $clinic->ID, 'clinic_slug' => $clinic_slug ], $doctor_page_link ) );

                            $website_safe = $website ? esc_url( $website ) : '';
                            $name_logo_link = $website_safe ? $website_safe : $clinic_link;

                            // Build doctors markup (small square image + name + specialties)
                            $doctors_markup = '';
                            if ( ! empty( $doctor_ids ) ) {
                                $docs = get_posts( [ 'post_type' => $this->doctor_cpt, 'post_status' => 'publish', 'post__in' => $doctor_ids, 'orderby' => 'post__in', 'posts_per_page' => -1 ] );
                                if ( ! empty( $docs ) ) {
                                    $rows = [];
                                    foreach ( $docs as $d ) {
                                        $d_img = has_post_thumbnail( $d->ID ) ? wp_get_attachment_image( get_post_thumbnail_id( $d->ID ), 'mgm-doctor-thumb', false, ['style'=>'width:48px;height:48px;object-fit:cover;border-radius:6px;'] ) : '';
                                        $d_specs = wp_get_post_terms( $d->ID, $this->taxonomy, [ 'fields' => 'names' ] );
                                        $d_specs_txt = ! empty( $d_specs ) ? esc_html( implode( ', ', $d_specs ) ) : '';
                                        $rows[] = '<div style="display:flex;gap:10px;align-items:center;padding:8px;border-bottom:1px solid #f1f1f1;">'
                                                . ( $d_img ? '<div style="flex:0 0 48px;">' . $d_img . '</div>' : '' )
                                                . '<div style="flex:1;min-width:0;"><div style="font-weight:700;color:#10273a;">' . esc_html( get_the_title( $d->ID ) ) . '</div><div	style="font-size:13px;color:#000;">' . $d_specs_txt . '</div></div>'
                                                . '</div>';
                                    }
                                    if ( ! empty( $rows ) ) $doctors_markup = '<div class="mgm-popup-doctors-html">' . implode( "\n", $rows ) . '</div>';
                                }
                            }
                            ?>
                            <article class="mgm-clinic-card mgm-clinic-line" data-searchtext="<?php echo esc_attr( $search_text ); ?>" data-specialties="<?php echo esc_attr( $specs_csv_ids ); ?>">
                                <div class="mgm-clinic-left" style="align-items:center;">
                                    <?php if ( $logo_inner ) : ?>
                                        <a class="mgm-clinic-logo-link" href="<?php echo esc_url( $name_logo_link ); ?>" target="<?php echo $website_safe ? '_blank' : '_self'; ?>" rel="<?php echo $website_safe ? 'noopener noreferrer' : 'noopener'; ?>" style="display:inline-block;text-decoration:none;">
                                            <div class="mgm-clinic-logo-small" aria-hidden="true" style="width:72px;height:72px;overflow:hidden;border-radius:8px;">
                                                <?php echo $logo_inner; ?>
                                            </div>
                                        </a>
                                    <?php endif; ?>

                                    <div class="mgm-clinic-info">
                                        <h3 class="mgm-clinic-title" style="display:inline-flex;align-items:center;gap:8px;margin:0;">
                                            <a href="<?php echo esc_url( $name_logo_link ); ?>" target="<?php echo $website_safe ? '_blank' : '_self'; ?>" rel="<?php echo $website_safe ? 'noopener noreferrer' : 'noopener'; ?>" style="text-decoration:none;color:inherit;font-weight:800;">
                                                <?php echo esc_html( get_the_title( $clinic->ID ) ); ?>
                                            </a>
                                            <button type="button" class="mgm-info-btn mgm-info-circle" aria-haspopup="dialog" aria-expanded="false" aria-label="<?php echo esc_attr__( 'Clinic info', 'mgm-manager-enhanced' ); ?>">!</button>
                                        </h3>

                                        <?php if ( $website ) : ?>
                                            <div class="mgm-clinic-website" style="margin-top:6px;">
                                                <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer" style="color:#000;font-weight:600;">
                                                    <?php echo esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ); ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ( ! empty( $specs_csv_names ) ) : ?>
                                            <div class="mgm-clinic-sub" style="color:#000;font-weight:700;margin-top:6px;"><?php echo esc_html( $specs_csv_names ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- hidden popup data used by JS -->
                                <div class="mgm-info-popup-data" style="display:none;">
                                    <?php if ( $logo_inner ) : ?>
                                        <div class="mgm-popup-logo-html"><?php echo $logo_inner; ?></div>
                                    <?php endif; ?>
                                    <div class="mgm-popup-clinic-name"><?php echo esc_html( get_the_title( $clinic->ID ) ); ?></div>
                                    <div class="mgm-popup-specs"><?php echo esc_html( $specs_csv_names ); ?></div>
                                    <?php if ( ! empty( $short ) ) : ?>
                                        <div class="mgm-popup-description"><?php echo esc_html( $short ); ?></div>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $doctors_markup ) ) : ?>
                                        <?php echo $doctors_markup; ?>
                                    <?php endif; ?>
                                    <?php if ( $website ) : ?>
                                        <a class="mgm-popup-website" href="<?php echo esc_url( $website ); ?>"><?php echo esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ); ?></a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php
                        endforeach;
                    else :
                        echo '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';
                    endif;
                    ?>
                </div>

                <div class="mgm-cta-panel" role="region" aria-label="<?php echo esc_attr__( 'Join MGM Clinic', 'mgm-manager-enhanced' ); ?>">
                    <div class="mgm-cta-text"><?php echo esc_html__( 'Are you a provider? Join MGM Clinic.', 'mgm-manager-enhanced' ); ?></div>
                    <div class="mgm-cta-actions">
                        <a class="mgm-cta-button" href="<?php echo $apply_link; ?>"><?php echo esc_html__( 'Join MGM Clinic', 'mgm-manager-enhanced' ); ?></a>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_doctor_directory( $atts ) {
        $atts = shortcode_atts( [ 'posts_per_page' => -1 ], $atts, 'mgm_find_doctor' );

        // show only top-level specialties in the filter select
        $terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => true, 'parent' => 0, 'orderby' => 'name' ] );
        $clinics = get_posts( [
            'post_type' => $this->clinic_cpt,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ] );

        $args = [
            'post_type'      => $this->doctor_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        $doctors = get_posts( $args );

        $doctor_page = get_page_by_title( 'Find a Doctor' );
        $clinic_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );

        $uid = 'd_' . wp_generate_password(6, false, false);

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'doctor_directory_heading' ) ); ?></h2>
            <?php
            $doctor_intro = $this->get_setting( 'doctor_directory_intro' );
            if ( ! empty( $doctor_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $doctor_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
                    <input class="mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'doctor_directory_search_placeholder' ) ); ?>" aria-label="<?php esc_attr_e( 'Search doctors', 'mgm-manager-enhanced' ); ?>"/>
                    <select class="mgm-specialty-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by specialty', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_directory_specialty_placeholder' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="mgm-clinic-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by clinic', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_directory_clinic_placeholder' ) ); ?></option>
                        <?php foreach ( $clinics as $c ) : ?>
                            <option value="<?php echo esc_attr( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mgm-result-count" role="status" aria-live="polite"></div>

                <div class="mgm-cards" id="mgm-cards" aria-live="polite">
                    <?php
                    if ( ! empty( $doctors ) ) :
                        foreach ( $doctors as $doc ) :
                            $spec_terms = wp_get_post_terms( $doc->ID, $this->taxonomy, [ 'fields' => 'all' ] );
                            $spec_ids   = [];
                            $spec_names = [];
                            if ( ! empty( $spec_terms ) && ! is_wp_error( $spec_terms ) ) {
                                foreach ( $spec_terms as $st ) {
                                    $spec_ids[]   = $st->term_id;
                                    $spec_names[] = $st->name;
                                }
                            }

                            $clinic_ids  = get_post_meta( $doc->ID, '_mgm_clinic_ids', true );
                            if ( ! is_array( $clinic_ids ) ) $clinic_ids = [];
                            $clinic_name = get_post_meta( $doc->ID, '_mgm_clinic', true );
                            $clinic_logo_img = '';
                            $clinic_link_to_page = '';
                            if ( ! empty( $clinic_ids ) ) {
                                $first_c = intval( $clinic_ids[0] );
                                if ( $first_c ) {
                                    $clinic_slug_for_link = get_post_field( 'post_name', $first_c );
                                    $clinic_link_to_page = esc_url( add_query_arg( [ 'clinic' => $first_c, 'clinic_slug' => $clinic_slug_for_link ], $clinic_page_link ) );
                                    if ( has_post_thumbnail( $first_c ) ) {
                                        $clinic_logo_img = wp_get_attachment_image( get_post_thumbnail_id( $first_c ), 'mgm-clinic-small', false, ['style'=>'width:72px;height:72px;object-fit:cover;border-radius:8px;'] );
                                    }
                                }
                            }

                            $phone       = get_post_meta( $doc->ID, '_mgm_phone', true );
                            $email       = get_post_meta( $doc->ID, '_mgm_email', true );
                            $website     = get_post_meta( $doc->ID, '_mgm_website', true );
                            $location    = get_post_meta( $doc->ID, '_mgm_location', true );
                            $description = get_post_meta( $doc->ID, '_mgm_description', true );

                            $search_text = strtolower( trim( get_the_title( $doc->ID ) . ' ' . implode( ', ', $spec_names ) . ' ' . $clinic_name . ' ' . $phone . ' ' . $location . ' ' . $description ) );
                            ?>
                            <article class="mgm-card" data-specialties="<?php echo esc_attr( implode( ',', $spec_ids ) ); ?>" data-searchtext="<?php echo esc_attr( $search_text ); ?>" data-clinics="<?php echo esc_attr( implode( ',', $clinic_ids ) ); ?>" tabindex="0" role="article" aria-label="<?php echo esc_attr( get_the_title( $doc->ID ) ); ?>">
                                <?php if ( has_post_thumbnail( $doc->ID ) ) : ?>
                                    <div class="mgm-photo" aria-hidden="true">
                                        <?php
                                            echo wp_get_attachment_image( get_post_thumbnail_id( $doc->ID ), 'mgm-doctor-medium', false, [ 'loading' => 'lazy', 'alt' => esc_attr( get_the_title( $doc->ID ) ) ] );
                                        ?>
                                    </div>
                                <?php endif; ?>

                                <div class="mgm-content">
                                    <div style="display:flex;gap:12px;align-items:center;">
                                        <?php if ( $clinic_logo_img ) : ?>
                                            <div class="mgm-clinic-small-logo"><?php echo $clinic_logo_img; ?></div>
                                        <?php endif; ?>
                                        <div style="flex:1;">
                                            <h3 class="mgm-name"><?php echo esc_html( get_the_title( $doc->ID ) ); ?></h3>
                                            <?php if ( ! empty( $spec_names ) ) : ?><div class="mgm-specialty"><?php echo esc_html( implode( ', ', $spec_names ) ); ?></div><?php endif; ?>
                                            <?php if ( $clinic_name ) : ?>
                                                <div style="margin-top:6px;">
                                                    <?php
                                                    $clinic_click_link = '';
                                                    if ( ! empty( $clinic_ids ) ) {
                                                        $first_c = intval( $clinic_ids[0] );
                                                        $clinic_website = $first_c ? get_post_meta( $first_c, '_mgm_website', true ) : '';
                                                        // Link clinic name: if the clinic has a website, link directly to that site (new tab). Otherwise link to the doctor-list filtered by clinic.
                                                        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
                                                        $doctor_page = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
                                                        $clinic_slug_for_link = $first_c ? get_post_field( 'post_name', $first_c ) : '';
                                                        $clinic_click_link = $doctor_page ? esc_url( add_query_arg( [ 'clinic' => $first_c, 'clinic_slug' => $clinic_slug_for_link ], get_permalink( $doctor_page ) ) ) : '';
                                                    }

                                                    if ( ! empty( $clinic_website ) ) {
                                                        // direct external link to clinic website
                                                        echo '<div style="display:flex;align-items:center;gap:8px;">';
                                                        echo '<a class="mgm-clinic-link" href="' . esc_url( $clinic_website ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $clinic_name ) . '</a>';
                                                        // small circular info button (opens popup with clinic info)
                                                        echo '<button type="button" class="mgm-info-btn mgm-info-circle" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr__( 'Clinic info', 'mgm-manager-enhanced' ) . '">!</button>';
                                                        echo '</div>';
                                                    } elseif ( $clinic_click_link ) {
                                                        echo '<div style="display:flex;align-items:center;gap:8px;">';
                                                        echo '<a class="mgm-clinic-link" href="' . esc_url( $clinic_click_link ) . '" target="_self" rel="noopener">' . esc_html( $clinic_name ) . '</a>';
                                                        echo '<button type="button" class="mgm-info-btn mgm-info-circle" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr__( 'Clinic info', 'mgm-manager-enhanced' ) . '">!</button>';
                                                        echo '</div>';
                                                    } else {
                                                        echo '<div style="display:flex;align-items:center;gap:8px;">';
                                                        echo '<span class="mgm-clinic-link">' . esc_html( $clinic_name ) . '</span>';
                                                        echo '<button type="button" class="mgm-info-btn mgm-info-circle" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr__( 'Clinic info', 'mgm-manager-enhanced' ) . '">!</button>';
                                                        echo '</div>';
                                                    }
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ( $description ) : ?><div class="mgm-desc"><?php echo esc_html( $description ); ?></div><?php endif; ?>

                                    <div style="flex:1"></div>

                                    <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
                                        <?php if ( $phone ) : ?>
                                            <div class="mgm-meta-row">
                                                <a class="mgm-meta-link" href="tel:<?php echo esc_attr( $phone ); ?>">
                                                    <svg class="mgm-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M6.62 10.79a15.053 15.053 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.02-.24c1.12.37 2.33.57 3.57.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.07 21 3 13.93 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.24.2 2.45.57 3.57a1 1 0 0 1-.25 1.02l-2.2 2.2z"/></svg>
                                                    <span class="mgm-meta-text"><?php echo esc_html( $phone ); ?></span>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $email ) : ?>
                                            <div class="mgm-meta-row">
                                                <a class="mgm-meta-link" href="mailto:<?php echo esc_attr( $email ); ?>">
                                                    <svg class="mgm-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5L4 8V6l8 5 8-5v2z"/></svg>
                                                    <span class="mgm-meta-text"><?php echo esc_html( $email ); ?></span>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $location ) : ?>
                                            <div class="mgm-meta-row">
                                                <div class="mgm-meta-link" aria-hidden="true">
                                                    <svg class="mgm-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
                                                    <span class="mgm-meta-text"><?php echo esc_html( $location ); ?></span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $website ) : ?>
                                            <div class="mgm-meta-row">
                                                <a class="mgm-meta-link" href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer">
                                                    <svg class="mgm-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M12 2C6.486 2 2 6.486 2 12s4.486 10 10 10 10-4.486 10-10S17.514 2 12 2zm1 17.93c-2.83-.48-5.07-2.72-5.55-5.55H6v-2h1.45C8.93 8.79 11.17 6.55 14 6.07V4h2v2.07c2.83.48 5.07 2.72 5.55 5.55H22v2h-0.45c-0.48 2.83-2.72 5.07-5.55 5.55V20h-2v-0.07z"/></svg>
                                                    <span class="mgm-meta-text"><?php echo esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ); ?></span>
                                                </a>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Info popup trigger -->
                                        <div style="margin-top:8px;">
                                            <?php
                                            // Prepare minimal hidden markup for popup data (safe escaped where possible)
                                            $clinic_logo_small = '';
                                            if ( ! empty( $clinic_ids ) ) {
                                                $first_c = intval( $clinic_ids[0] );
                                                if ( $first_c && has_post_thumbnail( $first_c ) ) {
                                                    // use a square image for popup (72x72)
                                                    $clinic_logo_small = wp_get_attachment_image( get_post_thumbnail_id( $first_c ), 'mgm-clinic-medium', false, ['style'=>'width:72px;height:72px;object-fit:cover;border-radius:8px;'] );
                                                } else {
                                                    $clinic_logo_small = '';
                                                }
                                            } else {
                                                $clinic_logo_small = '';
                                            }

                                            // Use hidden data container to allow JS to build popup with safe contents
                                            ?>
                                            <div class="mgm-info-popup-data" style="display:none;">
                                                <?php if ( ! empty( $clinic_logo_small ) ) : ?>
                                                    <div class="mgm-popup-logo-html"><?php echo $clinic_logo_small; ?></div>
                                                <?php endif; ?>
                                                <div class="mgm-popup-clinic-name"><?php echo esc_html( $clinic_name ); ?></div>
                                                <div class="mgm-popup-specs"><?php echo esc_html( implode( ', ', $spec_names ) ); ?></div>
                                                <?php if ( ! empty( $clinic_ids ) ) : 
                                                    $first_c = intval( $clinic_ids[0] );
                                                    $clinic_website = $first_c ? get_post_meta( $first_c, '_mgm_website', true ) : '';
                                                    if ( $clinic_website ) : ?>
                                                        <a class="mgm-popup-website" href="<?php echo esc_url( $clinic_website ); ?>"><?php echo esc_html( parse_url( $clinic_website, PHP_URL_HOST ) ?: $clinic_website ); ?></a>
                                                    <?php endif; 
                                                endif; ?>
                                            </div>
                                        </div>

                                    </div>
                                </div>
                            </article>
                        <?php endforeach;
                    else:
                        echo '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';
                    endif;
                    ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // New: List view for doctors (compact, responsive)
    public function shortcode_doctor_list_view( $atts ) {
        $atts = shortcode_atts( [ 'posts_per_page' => -1 ], $atts, 'mgm_find_doctor_list' );

        $terms = get_terms( [ 'taxonomy' => $this->taxonomy, 'hide_empty' => true, 'orderby' => 'name', 'parent' => 0 ] );
        $clinics = get_posts( [
            'post_type' => $this->clinic_cpt,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ] );

        $args = [
            'post_type'      => $this->doctor_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => intval( $atts['posts_per_page'] ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        ];
        $doctors = get_posts( $args );

        $uid = 'd_' . wp_generate_password(6, false, false);

        $apply_link = $this->get_clinic_apply_link();

        // For clinic links, prefer the "Find a Doctor List" page to trigger filtering
        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page_fallback = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page_fallback ? get_permalink( $doctor_page_fallback ) : add_query_arg( [], home_url( '/' ) );

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'doctor_list_heading' ) ); ?></h2>
            <?php
            $doctor_list_intro = $this->get_setting( 'doctor_list_intro' );
            if ( ! empty( $doctor_list_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $doctor_list_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;align-items:center;">
                    <input class="mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'doctor_list_search_placeholder' ) ); ?>" aria-label="<?php esc_attr_e( 'Search doctors', 'mgm-manager-enhanced' ); ?>"/>
                    <select class="mgm-specialty-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by specialty', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_list_specialty_placeholder' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="mgm-clinic-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by clinic', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_list_clinic_placeholder' ) ); ?></option>
                        <?php foreach ( $clinics as $c ) : ?>
                            <option value="<?php echo esc_attr( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mgm-result-count" role="status" aria-live="polite"></div>

                <div class="mgm-doctor-list" role="list">
                    <?php
                    if ( ! empty( $doctors ) ) :
                        foreach ( $doctors as $doc ) :
                            $spec_terms = wp_get_post_terms( $doc->ID, $this->taxonomy, [ 'fields' => 'names' ] );
                            $spec_names = is_array( $spec_terms ) ? implode( ', ', $spec_terms ) : '';
                            $clinic_ids  = get_post_meta( $doc->ID, '_mgm_clinic_ids', true );
                            if ( ! is_array( $clinic_ids ) ) $clinic_ids = [];
                            $clinic_name = get_post_meta( $doc->ID, '_mgm_clinic', true );
                            $phone       = get_post_meta( $doc->ID, '_mgm_phone', true );
                            $description = get_post_meta( $doc->ID, '_mgm_description', true );

                            $clinic_logo_img = '';
                            $clinic_click_link = '';
                            $clinic_website = '';
                            if ( ! empty( $clinic_ids ) ) {
                                $first_c = intval( $clinic_ids[0] );
                                if ( $first_c ) {
                                    if ( has_post_thumbnail( $first_c ) ) {
                                        $clinic_logo_img = wp_get_attachment_image( get_post_thumbnail_id( $first_c ), 'mgm-clinic-small', false, ['style'=>'width:72px;height:72px;object-fit:cover;border-radius:8px;'] );
                                    }
                                    $clinic_website = get_post_meta( $first_c, '_mgm_website', true );
                                    // Build link to doctor list page with filter (prefer Find a Doctor List)
                                    $clinic_slug_for_link = get_post_field( 'post_name', $first_c );
                                    $clinic_click_link = $doctor_page_link ? esc_url( add_query_arg( [ 'clinic' => $first_c, 'clinic_slug' => $clinic_slug_for_link ], $doctor_page_link ) ) : '';
                                }
                            }

                            $search_text = strtolower( trim( get_the_title( $doc->ID ) . ' ' . $spec_names . ' ' . $clinic_name . ' ' . $phone . ' ' . $description ) );
                            ?>
                            <div class="mgm-doctor-line" role="listitem" data-searchtext="<?php echo esc_attr( $search_text ); ?>" data-specialties="<?php echo esc_attr( implode( ',', (array)wp_get_post_terms( $doc->ID, $this->taxonomy, ['fields'=>'ids'] ) ) ); ?>" data-clinics="<?php echo esc_attr( implode( ',', $clinic_ids ) ); ?>">
                                <?php if ( has_post_thumbnail( $doc->ID ) ) : ?>
                                    <div class="mgm-doctor-photo" aria-hidden="true">
                                        <?php echo wp_get_attachment_image( get_post_thumbnail_id( $doc->ID ), [84,84], false, ['style'=>'width:84px;height:84px;object-fit:cover;border-radius:8px;'] ); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="mgm-doctor-content">
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                                        <div style="min-width:0;">
                                            <div class="mgm-name"><?php echo esc_html( get_the_title( $doc->ID ) ); ?></div>
                                            <?php if ( $spec_names ) : ?><div class="mgm-spec"><?php echo esc_html( $spec_names ); ?></div><?php endif; ?>
                                            <?php if ( $clinic_name ) : ?>
                                                <div style="margin-top:6px;">
                                                    <?php
                                                    // Clinic name: if the clinic has an external website, link to that (new tab)
                                                    if ( ! empty( $clinic_website ) ) {
                                                        echo '<a class="mgm-clinic-link" href="' . esc_url( $clinic_website ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $clinic_name ) . '</a>';
                                                    } elseif ( $clinic_click_link ) {
                                                        echo '<a class="mgm-clinic-link" href="' . esc_url( $clinic_click_link ) . '" target="_self" rel="noopener">' . esc_html( $clinic_name ) . '</a>';
                                                    } else {
                                                        echo esc_html( $clinic_name );
                                                    }
                                                    ?>
                                                    &nbsp;
                                                    <button type="button" class="mgm-info-btn mgm-info-circle" aria-haspopup="dialog" aria-expanded="false" aria-label="<?php echo esc_attr__( 'Clinic info', 'mgm-manager-enhanced' ); ?>">!</button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div style="flex:0 0 140px;text-align:right;">
                                            <?php if ( $phone ) : ?><div style="font-weight:700;color:#10273a;"><?php echo esc_html( $phone ); ?></div><?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- hidden popup data (used by JS to populate popup) -->
                                <div class="mgm-info-popup-data" style="display:none;">
                                    <?php if ( ! empty( $clinic_logo_img ) ) : ?>
                                        <div class="mgm-popup-logo-html"><?php echo $clinic_logo_img; ?></div>
                                    <?php endif; ?>
                                    <div class="mgm-popup-clinic-name"><?php echo esc_html( $clinic_name ); ?></div>
                                    <div class="mgm-popup-specs"><?php echo esc_html( $spec_names ); ?></div>
                                    <?php if ( ! empty( $clinic_website ) ) : ?>
                                        <a class="mgm-popup-website" href="<?php echo esc_url( $clinic_website ); ?>"><?php echo esc_html( parse_url( $clinic_website, PHP_URL_HOST ) ?: $clinic_website ); ?></a>
                                    <?php endif; ?>
                                    <?php if ( ! empty( get_post_meta( $clinic_ids[0] ?? 0, '_mgm_short_description', true ) ) ) : ?>
                                        <div class="mgm-popup-description"><?php echo esc_html( get_post_meta( $clinic_ids[0], '_mgm_short_description', true ) ); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php
                        endforeach;
                    else:
                        echo '<p>' . esc_html( $this->get_setting( 'doctor_list_no_results' ) ) . '</p>';
                    endif;
                    ?>
                </div>

                <div class="mgm-cta-panel" role="region" aria-label="<?php echo esc_attr__( 'Join MGM Clinic if you are a provider', 'mgm-manager-enhanced' ); ?>">
                    <div class="mgm-cta-text"><?php echo esc_html__( 'Are you a healthcare provider?', 'mgm-manager-enhanced' ); ?></div>
                    <div class="mgm-cta-actions">
                        <a class="mgm-cta-button" href="<?php echo $apply_link; ?>"><?php echo esc_html__( 'Join MGM Clinic', 'mgm-manager-enhanced' ); ?></a>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // Clinics horizontal scroll shortcode (stacked logo on top, name, truncated website, hidden scrollbar)
    public function shortcode_clinics_horizontal_scroll( $atts ) {
        $atts = shortcode_atts( [
            'ids' => '',
            'per_view_desktop' => 3,
            'per_view_tablet'  => 2,
            'per_view_mobile'  => 1,
        ], $atts, 'mgm_clinics_scroll' );

        $ids = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
        if ( empty( $ids ) ) return '<p>' . esc_html__( 'No clinics selected for display.', 'mgm-manager-enhanced' ) . '</p>';

        $args = [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => count( $ids ),
            'post__in'       => $ids,
            'orderby'        => 'post__in',
        ];
        $clinics = get_posts( $args );
        if ( empty( $clinics ) ) return '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';

        // Prefer "Find a Doctor List" page for filter links
        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );

        ob_start();
        ?>
        <div class="mgm-horizontal-scroll-wrapper mgm-scroll-widget" role="list" data-desktop="<?php echo intval($atts['per_view_desktop']); ?>" data-tablet="<?php echo intval($atts['per_view_tablet']); ?>" data-mobile="<?php echo intval($atts['per_view_mobile']); ?>" data-auto="1" data-auto-speed="42" style="max-width:100%; margin: 0 auto;">
            <?php foreach ( $clinics as $clinic ) {
                $clinic_slug = get_post_field( 'post_name', $clinic->ID );
                $permalink = esc_url( add_query_arg( [ 'clinic' => $clinic->ID, 'clinic_slug' => $clinic_slug ], $doctor_page_link ) );
                // small square logo - only keep actual image, do not render placeholder
                $logo = has_post_thumbnail( $clinic->ID ) ? get_the_post_thumbnail( $clinic->ID, 'mgm-clinic-small', ['style'=>'width:64px;height:64px;object-fit:cover;border-radius:8px;display:block;'] ) : '';
                $website = get_post_meta( $clinic->ID, '_mgm_website', true );
                $website_host = $website ? esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ) : '';
                ?>
                <div class="mgm-horizontal-clinic-card" role="listitem" tabindex="0" aria-label="<?php echo esc_attr( get_the_title( $clinic->ID ) ); ?>" style="width:260px;">
                    <?php if ( $logo ) : ?>
                        <a href="<?php echo esc_url( $permalink ); ?>" class="mgm-horizontal-clinic-logo" title="<?php echo esc_attr( get_the_title( $clinic->ID ) ); ?>">
                            <?php echo $logo; ?>
                        </a>
                    <?php endif; ?>

                    <h3 class="mgm-horizontal-clinic-name" title="<?php echo esc_attr( get_the_title( $clinic->ID ) ); ?>"><?php echo esc_html( get_the_title( $clinic->ID ) ); ?></h3>

                    <?php if ( $website_host ) : ?>
                        <div class="mgm-horizontal-clinic-website" title="<?php echo esc_attr( $website_host ); ?>">
                            <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer"><?php echo $website_host; ?></a>
                        </div>
                    <?php endif; ?>

                                    </div>
                                </div>
                            </article>
                        <?php endforeach;
                    else:
                        echo '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';
                    endif;
                    ?>
                    <div class="mgm-horizontal-clinic-actions">
                        <a class="mgm-doctors-link" href="<?php echo esc_url( $permalink ); ?>" style="background:transparent;border:none;color:<?php echo esc_attr($this->accent); ?>;font-weight:700;font-size:13px;text-decoration:none;padding:6px 8px;border-radius:6px;">
                            <?php esc_html_e( 'Doctors', 'mgm-manager-enhanced' ); ?>
                        </a>
                    </div>
                </div>
            <?php } ?>
        </div>
        <style>
        .mgm-scroll-widget .mgm-horizontal-clinic-card{flex:0 0 auto;}
        @media(min-width:1000px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / <?php echo intval($atts['per_view_desktop']); ?> - 12px);} }
        @media(min-width:600px) and (max-width:999px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / <?php echo intval($atts['per_view_tablet']); ?> - 12px);} }
        @media(max-width:599px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / <?php echo intval($atts['per_view_mobile']); ?> - 12px);} }

        /* ensure consistent inner sizing and hide scrollbar visually */
        .mgm-horizontal-scroll-wrapper { -ms-overflow-style: none; scrollbar-width: none; }
        .mgm-horizontal-scroll-wrapper::-webkit-scrollbar { height: 0; width: 0; display: none; }

        .mgm-horizontal-clinic-card { display:flex; flex-direction:column; align-items:center; text-align:center; min-height:220px; box-sizing:border-box; padding:12px; }
        .mgm-horizontal-clinic-logo img { width:64px; height:64px; object-fit:cover; border-radius:8px; display:block; margin:6px auto 10px; }
        .mgm-horizontal-clinic-name { margin:0 0 6px 0; font-weight:700; font-size:15px; color:#000; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; width:100%; }
        .mgm-horizontal-clinic-website a { color:#000 !important; font-weight:600; text-decoration:none; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; width:100%; font-size:13px; opacity:0.95; }
        .mgm-horizontal-clinic-actions { margin-top:auto; width:100%; display:flex; justify-content:center; }
        .mgm-doctors-link:hover { text-decoration:underline; }
        </style>
        <?php
        return ob_get_clean();
    }

    public function shortcode_clinic_hero_carousel( $atts ) {
        $atts = shortcode_atts( [
            'ids'      => '',
            'autoplay' => '1',
            'interval' => 6000,
        ], $atts, 'mgm_clinic_hero_carousel' );

        $ids = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
        if ( ! empty( $ids ) ) {
            $args = [
                'post_type'      => $this->clinic_cpt,
                'post_status'    => 'publish',
                'post__in'       => $ids,
                'orderby'        => 'post__in',
                'posts_per_page' => count( $ids ),
            ];
        } else {
            $args = [
                'post_type'      => $this->clinic_cpt,
                'post_status'    => 'publish',
                'posts_per_page' => 5,
                'orderby'        => [ 'menu_order' => 'ASC', 'date' => 'DESC' ],
            ];
        }

        $clinics = get_posts( $args );
        if ( empty( $clinics ) ) {
            return '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';
        }

        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page      = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );

        $uid       = 'mgmHero_' . wp_generate_password( 6, false, false );
        $autoplay  = intval( $atts['autoplay'] ) === 1 ? '1' : '0';
        $interval  = max( 3000, intval( $atts['interval'] ) );
        $count     = count( $clinics );

        ob_start();
        ?>
        <div class="mgm-hero-carousel" id="<?php echo esc_attr( $uid ); ?>" data-autoplay="<?php echo esc_attr( $autoplay ); ?>" data-interval="<?php echo esc_attr( $interval ); ?>">
            <div class="mgm-hero-slides">
                <?php foreach ( $clinics as $index => $clinic ) :
                    $background_url = get_the_post_thumbnail_url( $clinic->ID, 'full' );
                    $background_style = $background_url
                        ? 'background-image:url(' . esc_url( $background_url ) . ');'
                        : 'background-image:linear-gradient(135deg, rgba(16,39,58,0.82), rgba(16,39,58,0.6));';
                    $logo = has_post_thumbnail( $clinic->ID )
                        ? get_the_post_thumbnail( $clinic->ID, 'medium', [ 'class' => 'mgm-hero-logo-img' ] )
                        : '';
                    $spec_terms = wp_get_post_terms( $clinic->ID, $this->taxonomy, [ 'fields' => 'names' ] );
                    $specs      = ! empty( $spec_terms ) ? implode( ', ', $spec_terms ) : '';
                    $short_desc_raw = get_post_meta( $clinic->ID, '_mgm_short_description', true );
                    $short_desc     = $short_desc_raw ? wp_trim_words( wp_strip_all_tags( $short_desc_raw ), 28, '…' ) : '';
                    $clinic_slug    = get_post_field( 'post_name', $clinic->ID );
                    $permalink      = esc_url( add_query_arg( [ 'clinic' => $clinic->ID, 'clinic_slug' => $clinic_slug ], $doctor_page_link ) );
                    $website        = get_post_meta( $clinic->ID, '_mgm_website', true );
                    $website_host   = $website ? esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ) : '';
                    ?>
                    <article class="mgm-hero-slide<?php echo $index === 0 ? ' is-active' : ''; ?>" style="<?php echo esc_attr( $background_style ); ?>">
                        <div class="mgm-hero-glass">
                            <?php if ( $logo ) : ?>
                                <div class="mgm-hero-logo" aria-hidden="true"><?php echo $logo; ?></div>
                            <?php endif; ?>
                            <h3 class="mgm-hero-title"><?php echo esc_html( get_the_title( $clinic->ID ) ); ?></h3>
                            <?php if ( $specs ) : ?><div class="mgm-hero-specs"><?php echo esc_html( $specs ); ?></div><?php endif; ?>
                            <?php if ( $short_desc ) : ?><p class="mgm-hero-description"><?php echo esc_html( $short_desc ); ?></p><?php endif; ?>
                            <div class="mgm-hero-actions">
                                <a class="mgm-hero-btn mgm-hero-btn-primary" href="<?php echo $permalink; ?>"><?php esc_html_e( 'Explore this clinic', 'mgm-manager-enhanced' ); ?></a>
                                <?php if ( $website ) : ?>
                                    <a class="mgm-hero-btn mgm-hero-btn-secondary" href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer"><?php echo $website_host; ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ( $count > 1 ) : ?>
                <button class="mgm-hero-nav mgm-hero-prev" type="button" aria-label="<?php echo esc_attr__( 'Previous clinic', 'mgm-manager-enhanced' ); ?>">&#8592;</button>
                <button class="mgm-hero-nav mgm-hero-next" type="button" aria-label="<?php echo esc_attr__( 'Next clinic', 'mgm-manager-enhanced' ); ?>">&#8594;</button>
                <div class="mgm-hero-dots" role="tablist">
                    <?php foreach ( $clinics as $index => $clinic ) : ?>
                        <button class="mgm-hero-dot<?php echo $index === 0 ? ' is-active' : ''; ?>" type="button" data-index="<?php echo esc_attr( $index ); ?>" aria-label="<?php printf( esc_attr__( 'Show clinic %d', 'mgm-manager-enhanced' ), $index + 1 ); ?>" aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <style>
        #<?php echo esc_attr( $uid ); ?>.mgm-hero-carousel{position:relative;overflow:hidden;border-radius:28px;min-height:420px;background:#0a1b2a;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-slides{position:relative;height:100%;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-slide{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding:48px;opacity:0;transition:opacity .6s ease; background-size:cover;background-position:center;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-slide::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(10,25,40,0.75),rgba(10,25,40,0.35));}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-slide.is-active{opacity:1;z-index:2;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-glass{position:relative;z-index:3;background:rgba(255,255,255,0.18);backdrop-filter:blur(18px);border-radius:26px;padding:36px;max-width:520px;width:100%;box-shadow:0 28px 80px rgba(16,39,58,0.35);border:1px solid rgba(255,255,255,0.38);color:#fff;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-logo{margin-bottom:18px;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-logo-img{width:96px;height:96px;object-fit:cover;border-radius:20px;box-shadow:0 18px 40px rgba(16,39,58,0.32);}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-title{margin:0 0 12px 0;font-size:2.1rem;line-height:1.15;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-specs{font-weight:700;margin-bottom:12px;opacity:0.9;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-description{margin:0 0 18px 0;font-size:1.02rem;line-height:1.6;opacity:0.92;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-actions{display:flex;flex-wrap:wrap;gap:14px;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn{display:inline-flex;align-items:center;justify-content:center;border-radius:999px;padding:12px 24px;font-weight:700;text-decoration:none;transition:background .25s ease, transform .25s ease;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn-primary{background:<?php echo esc_attr( $this->accent ); ?>;color:#fff;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn-primary:hover{transform:translateY(-2px);}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn-secondary{border:1px solid rgba(255,255,255,0.55);color:#fff;background:rgba(255,255,255,0.22);}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn-secondary:hover{background:rgba(255,255,255,0.32);}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-nav{position:absolute;top:50%;transform:translateY(-50%);background:rgba(12,28,42,0.45);border:1px solid rgba(255,255,255,0.45);color:#fff;width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;cursor:pointer;transition:background .25s ease;z-index:4;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-prev{left:20px;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-next{right:20px;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-nav:hover{background:rgba(12,28,42,0.7);}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-dots{position:absolute;bottom:26px;left:50%;transform:translateX(-50%);display:flex;gap:10px;z-index:4;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-dot{width:12px;height:12px;border-radius:50%;border:1px solid rgba(255,255,255,0.6);background:transparent;cursor:pointer;transition:background .25s ease, transform .25s ease;}
        #<?php echo esc_attr( $uid ); ?> .mgm-hero-dot.is-active{background:<?php echo esc_attr( $this->accent ); ?>;border-color:<?php echo esc_attr( $this->accent ); ?>;transform:scale(1.1);}
        @media(max-width:900px){
            #<?php echo esc_attr( $uid ); ?>.mgm-hero-carousel{min-height:360px;border-radius:22px;}
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-slide{padding:28px;}
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-glass{padding:26px;border-radius:20px;}
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-title{font-size:1.75rem;}
        }
        @media(max-width:599px){
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-nav{display:none;}
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-actions{flex-direction:column;align-items:stretch;}
            #<?php echo esc_attr( $uid ); ?> .mgm-hero-btn{width:100%;}
        }
        </style>

        <script>
        (function(){
            var root = document.getElementById('<?php echo esc_js( $uid ); ?>');
            if (!root) return;
            var slides = Array.prototype.slice.call(root.querySelectorAll('.mgm-hero-slide'));
            if (!slides.length) return;
            var dots = Array.prototype.slice.call(root.querySelectorAll('.mgm-hero-dot'));
            var prev = root.querySelector('.mgm-hero-prev');
            var next = root.querySelector('.mgm-hero-next');
            var autoplay = root.getAttribute('data-autoplay') === '1';
            var interval = parseInt(root.getAttribute('data-interval'), 10) || 6000;
            var current = 0;
            var timer = null;

            function setActive(index){
                slides.forEach(function(slide, idx){ slide.classList.toggle('is-active', idx === index); });
                dots.forEach(function(dot, idx){
                    var isActive = idx === index;
                    dot.classList.toggle('is-active', isActive);
                    dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
                current = index;
            }

            function goNext(){ setActive( (current + 1) % slides.length ); }
            function goPrev(){ setActive( (current - 1 + slides.length) % slides.length ); }

            function stopAuto(){ if (timer) { clearInterval(timer); timer = null; } }
            function startAuto(){
                if (!autoplay || slides.length < 2) return;
                stopAuto();
                timer = setInterval(goNext, interval);
            }

            if (prev) prev.addEventListener('click', function(){ goPrev(); startAuto(); });
            if (next) next.addEventListener('click', function(){ goNext(); startAuto(); });
            dots.forEach(function(dot){
                dot.addEventListener('click', function(){
                    var idx = parseInt(dot.getAttribute('data-index'), 10);
                    if (isNaN(idx)) return;
                    setActive(idx);
                    startAuto();
                });
            });

            root.addEventListener('mouseenter', stopAuto);
            root.addEventListener('mouseleave', startAuto);

            setActive(0);
            startAuto();
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    // Doctors horizontal scroll shortcode
    public function shortcode_doctors_horizontal_scroll( $atts ) {
        $atts = shortcode_atts( [
            'ids' => '',
            'per_view_desktop' => 3,
            'per_view_tablet'  => 2,
            'per_view_mobile'  => 1,
        ], $atts, 'mgm_doctors_scroll' );

        $ids = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
        if ( empty( $ids ) ) return '<p>' . esc_html__( 'No doctors selected for display.', 'mgm-manager-enhanced' ) . '</p>';

        $args = [
            'post_type'      => $this->doctor_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => count( $ids ),
            'post__in'       => $ids,
            'orderby'        => 'post__in',
        ];
        $doctors = get_posts( $args );
        if ( empty( $doctors ) ) return '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';

        ob_start();
        ?>
        <div class="mgm-horizontal-scroll-wrapper mgm-scroll-widget" role="list" data-desktop="<?php echo intval($atts['per_view_desktop']); ?>" data-tablet="<?php echo intval($atts['per_view_tablet']); ?>" data-mobile="<?php echo intval($atts['per_view_mobile']); ?>" data-auto="1" data-auto-speed="42" style="max-width:100%; margin: 0 auto;">
            <?php foreach ( $doctors as $doc ) {
                $thumb = has_post_thumbnail( $doc->ID ) ? get_the_post_thumbnail( $doc->ID, 'mgm-doctor-medium' ) : '';
                ?>
                <div class="mgm-horizontal-doctor-card" role="listitem" style="text-decoration:none;color:inherit;width:260px;">
                    <?php if ( $thumb ) : ?>
                        <div class="mgm-horizontal-doctor-photo"><?php echo $thumb; ?></div>
                    <?php endif; ?>
                    <div style="padding:10px;"><h3 style="margin:0;font-weight:700;"><?php echo esc_html($doc->post_title); ?></h3></div>
                </div>
            <?php } ?>
        </div>
        <style>
            .mgm-scroll-widget .mgm-horizontal-doctor-card{flex:0 0 auto;}
            @media(min-width:1000px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / <?php echo intval($atts['per_view_desktop']); ?> - 12px);} }
            @media(min-width:600px) and (max-width:999px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / <?php echo intval($atts['per_view_tablet']); ?> - 12px);} }
            @media(max-width:599px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / <?php echo intval($atts['per_view_mobile']); ?> - 12px);} }
        </style>
        <?php
        return ob_get_clean();
    }

    // Clinic doctors list (used inside panels)
    public function shortcode_clinic_doctors( $atts ) {
        $clinic_id = isset( $atts['id'] ) ? intval( wp_unslash( $atts['id'] ) ) : 0;
        if ( ! $clinic_id ) return '';

        $doctor_ids = get_post_meta( $clinic_id, '_mgm_doctor_ids', true );
        if ( ! is_array( $doctor_ids ) || empty( $doctor_ids ) ) return '<p>' . esc_html__( 'No doctors listed for this clinic.', 'mgm-manager-enhanced' ) . '</p>';

        $args = [
            'post_type' => $this->doctor_cpt,
            'post_status' => 'publish',
            'post__in' => $doctor_ids,
            'posts_per_page' => -1,
            'orderby' => 'post__in',
        ];
        $doctors = get_posts( $args );

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( $this->get_setting( 'doctor_list_heading' ) ); ?></h2>
            <?php
            $doctor_list_intro = $this->get_setting( 'doctor_list_intro' );
            if ( ! empty( $doctor_list_intro ) ) {
                echo '<div class="mgm-intro">' . wp_kses_post( wpautop( $doctor_list_intro ) ) . '</div>';
            }
            ?>

            <div class="mgm-directory" data-uid="<?php echo esc_attr( $uid ); ?>">
                <div class="mgm-filters">
                    <input class="mgm-search" type="search" placeholder="<?php echo esc_attr( $this->get_setting( 'doctor_list_search_placeholder' ) ); ?>" aria-label="<?php esc_attr_e( 'Search doctors', 'mgm-manager-enhanced' ); ?>"/>
                    <select class="mgm-specialty-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by specialty', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_list_specialty_placeholder' ) ); ?></option>
                        <?php foreach ( $terms as $t ) : ?>
                            <option value="<?php echo esc_attr( $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select class="mgm-clinic-select mgm-select" aria-label="<?php esc_attr_e( 'Filter by clinic', 'mgm-manager-enhanced' ); ?>">
                        <option value="all"><?php echo esc_html( $this->get_setting( 'doctor_list_clinic_placeholder' ) ); ?></option>
                        <?php foreach ( $clinics as $c ) : ?>
                            <option value="<?php echo esc_attr( $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
        if ( ! empty( $doctors ) ) {
            echo '<div style="display:flex;flex-direction:column;gap:8px;">';
            foreach ( $doctors as $d ) {
                $specs = wp_get_post_terms( $d->ID, $this->taxonomy, ['fields'=>'names'] );
                echo '<div style="padding:8px;border:1px solid #eef2f2;border-radius:6px;background:#fff;">';
                echo '<div style="font-weight:700;">' . esc_html( get_the_title( $d->ID ) ) . '</div>';
                if ( ! empty( $specs ) ) echo '<div style="color:#000;font-weight:700;">' . esc_html( implode( ', ', $specs ) ) . '</div>';
                echo '</div>';
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';
        }
        return ob_get_clean();
    }

    // Clinic page shortcode - displays doctors filtered by clinic from URL parameters
    public function shortcode_clinic_page( $atts ) {
        $clinic_id = isset( $_GET['clinic'] ) ? intval( wp_unslash( $_GET['clinic'] ) ) : 0;

        if ( ! $clinic_id ) {
            return '<p>' . esc_html__( 'No clinic specified.', 'mgm-manager-enhanced' ) . '</p>';
        }

        $clinic = get_post( $clinic_id );
        if ( ! $clinic || $clinic->post_type !== $this->clinic_cpt ) {
            return '<p>' . esc_html__( 'Clinic not found.', 'mgm-manager-enhanced' ) . '</p>';
        }

        $doctor_ids = get_post_meta( $clinic_id, '_mgm_doctor_ids', true );
        if ( ! is_array( $doctor_ids ) || empty( $doctor_ids ) ) {
            return '<div class="mgm-wrap"><h2>' . esc_html( get_the_title( $clinic_id ) ) . '</h2><p>' . esc_html__( 'No doctors listed for this clinic.', 'mgm-manager-enhanced' ) . '</p></div>';
        }

        $args = [
            'post_type' => $this->doctor_cpt,
            'post_status' => 'publish',
            'post__in' => $doctor_ids,
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ];
        $doctors = get_posts( $args );

        ob_start();
        ?>
        <div class="mgm-wrap">
            <h2 class="mgm-heading"><?php echo esc_html( get_the_title( $clinic_id ) ); ?> - <?php esc_html_e( 'Doctors', 'mgm-manager-enhanced' ); ?></h2>

            <?php if ( ! empty( $doctors ) ) : ?>
                <div class="mgm-cards" id="mgm-clinic-doctors-list">
                    <?php foreach ( $doctors as $doc ) :
                        $spec_terms = wp_get_post_terms( $doc->ID, $this->taxonomy, [ 'fields' => 'names' ] );
                        $spec_names = is_array( $spec_terms ) ? implode( ', ', $spec_terms ) : '';
                        $phone = get_post_meta( $doc->ID, '_mgm_phone', true );
                        $email = get_post_meta( $doc->ID, '_mgm_email', true );
                        $location = get_post_meta( $doc->ID, '_mgm_location', true );
                        $description = get_post_meta( $doc->ID, '_mgm_description', true );
                        ?>
                        <article class="mgm-card" tabindex="0" role="article" aria-label="<?php echo esc_attr( get_the_title( $doc->ID ) ); ?>">
                            <?php if ( has_post_thumbnail( $doc->ID ) ) : ?>
                                <div class="mgm-photo" aria-hidden="true">
                                    <?php echo wp_get_attachment_image( get_post_thumbnail_id( $doc->ID ), 'medium', false, ['style'=>'width:100%;height:200px;object-fit:cover;border-radius:8px;'] ); ?>
                                </div>
                            <?php endif; ?>
                            <div class="mgm-content">
                                <h3 class="mgm-title"><?php echo esc_html( get_the_title( $doc->ID ) ); ?></h3>
                                <?php if ( $spec_names ) : ?>
                                    <div class="mgm-sub" style="color:#000;font-weight:700;"><?php echo esc_html( $spec_names ); ?></div>
                                <?php endif; ?>
                                <?php if ( $location ) : ?>
                                    <div class="mgm-location"><?php echo esc_html( $location ); ?></div>
                                <?php endif; ?>
                                <?php if ( $phone ) : ?>
                                    <div class="mgm-phone"><?php echo esc_html( $phone ); ?></div>
                                <?php endif; ?>
                                <?php if ( $email ) : ?>
                                    <div class="mgm-email"><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></div>
                                <?php endif; ?>
                                <?php if ( $description ) : ?>
                                    <div class="mgm-desc"><?php echo esc_html( $description ); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php
                        endforeach;
                    else:
                        echo '<p>' . esc_html( $this->get_setting( 'doctor_list_no_results' ) ) . '</p>';
                    endif;
                    ?>
                </div>

                <div class="mgm-cta-panel" role="region" aria-label="<?php echo esc_attr__( 'Join MGM Clinic if you are a provider', 'mgm-manager-enhanced' ); ?>">
                    <div class="mgm-cta-text"><?php echo esc_html__( 'Are you a healthcare provider?', 'mgm-manager-enhanced' ); ?></div>
                    <div class="mgm-cta-actions">
                        <a class="mgm-cta-button" href="<?php echo $apply_link; ?>"><?php echo esc_html__( 'Join MGM Clinic', 'mgm-manager-enhanced' ); ?></a>
                    </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else : ?>
                <p><?php esc_html_e( 'No doctors found for this clinic.', 'mgm-manager-enhanced' ) ?></p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    // Clinics horizontal scroll shortcode (stacked logo on top, name, truncated website, hidden scrollbar)
    public function shortcode_clinics_horizontal_scroll( $atts ) {
        $atts = shortcode_atts( [
            'ids' => '',
            'per_view_desktop' => 3,
            'per_view_tablet'  => 2,
            'per_view_mobile'  => 1,
        ], $atts, 'mgm_clinics_scroll' );

        $ids = array_filter( array_map( 'intval', explode( ',', $atts['ids'] ) ) );
        if ( empty( $ids ) ) return '<p>' . esc_html__( 'No clinics selected for display.', 'mgm-manager-enhanced' ) . '</p>';

        $args = [
            'post_type'      => $this->clinic_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => count( $ids ),
            'post__in'       => $ids,
            'orderby'        => 'post__in',
        ];
        $clinics = get_posts( $args );
        if ( empty( $clinics ) ) return '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';

        // Prefer "Find a Doctor List" page for filter links
        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );
    /* ---------------------------
       Admin pending lists & actions
       --------------------------- */

    public function add_admin_submenus() {
        add_menu_page( __( 'MGM Manager Control Center', 'mgm-manager-enhanced' ), __( 'MGM Manager', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_manager_control', [ $this, 'render_control_center' ], 'dashicons-admin-generic', 56 );
        add_submenu_page( 'mgm_manager_control', __( 'Control Center', 'mgm-manager-enhanced' ), __( 'Control Center', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_manager_control', [ $this, 'render_control_center' ] );

        add_submenu_page( 'edit.php?post_type=' . $this->doctor_cpt, __( 'Pending Doctor Applications', 'mgm-manager-enhanced' ), __( 'Pending Applications', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_pending_doctors', [ $this, 'pending_doctors_page' ] );
        add_submenu_page( 'edit.php?post_type=' . $this->clinic_cpt, __( 'Pending Clinic Applications', 'mgm-manager-enhanced' ), __( 'Pending Applications', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_pending_clinics', [ $this, 'pending_clinics_page' ] );
    }

    public function pending_doctors_page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        $pending = get_posts( [
            'post_type'   => $this->doctor_cpt,
            'post_status' => [ 'draft', 'pending' ],
            'numberposts' => -1,
        ] );
        echo '<div class="wrap"><h1>' . esc_html__( 'Pending Doctor Applications', 'mgm-manager-enhanced' ) . '</h1>';
        if ( empty( $pending ) ) { echo '<p>' . esc_html__( 'No pending applications.', 'mgm-manager-enhanced' ) . '</p></div>'; return; }
        echo '<table class="widefat fixed" cellspacing="0"><thead><tr><th>' . esc_html__( 'Name', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Specialty', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Clinic', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Location', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Email', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Submitted', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Actions', 'mgm-manager-enhanced' ) . '</th></tr></thead><tbody>';
        foreach ( $pending as $p ) {
            $spec_terms = wp_get_post_terms( $p->ID, $this->taxonomy );
            $spec = ( ! empty( $spec_terms ) ) ? $spec_terms[0]->name : '';
            $clinic = get_post_meta( $p->ID, '_mgm_clinic', true );
            $location = get_post_meta( $p->ID, '_mgm_location', true );
            $email = get_post_meta( $p->ID, '_mgm_email', true );
            $date = get_post_time( 'F j, Y', false, $p );
            $approve_url = wp_nonce_url( add_query_arg( [ 'action' => 'mgm_doctor_approve', 'post' => $p->ID ], admin_url( 'admin.php' ) ), 'mgm_approve_' . $p->ID );
            $edit_link = get_edit_post_link( $p->ID );
            $trash_link = get_delete_post_link( $p->ID );
            echo '<tr>';
            echo '<td><strong>' . esc_html( $p->post_title ) . '</strong></td>';
            echo '<td>' . esc_html( $spec ) . '</td>';
            echo '<td>' . esc_html( $clinic ) . '</td>';
            echo '<td>' . esc_html( $location ) . '</td>';
            echo '<td>' . esc_html( $email ) . '</td>';
            echo '<td>' . esc_html( $date ) . '</td>';
            echo '<td>';
            echo '<a class="button" href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Edit', 'mgm-manager-enhanced' ) . '</a> ';
            echo '<a class="button button-primary" href="' . esc_url( $approve_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Approve this application?', 'mgm-manager-enhanced' ) ) . '\');">' . esc_html__( 'Approve', 'mgm-manager-enhanced' ) . '</a> ';
            echo '<a class="button" href="' . esc_url( $trash_link ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this application?', 'mgm-manager-enhanced' ) ) . '\');">' . esc_html__( 'Delete', 'mgm-manager-enhanced' ) . '</a>';
            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    public function pending_clinics_page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        $pending = get_posts( [
            'post_type'   => $this->clinic_cpt,
            'post_status' => [ 'draft', 'pending' ],
            'numberposts' => -1,
        ] );
        echo '<div class="wrap"><h1>' . esc_html__( 'Pending Clinic Applications', 'mgm-manager-enhanced' ) . '</h1>';
        if ( empty( $pending ) ) { echo '<p>' . esc_html__( 'No pending applications.', 'mgm-manager-enhanced' ) . '</p></div>'; return; }
        echo '<table class="widefat fixed" cellspacing="0"><thead><tr><th>' . esc_html__( 'Name', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Specialties', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Locations', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Phone', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Submitted', 'mgm-manager-enhanced' ) . '</th><th>' . esc_html__( 'Actions', 'mgm-manager-enhanced' ) . '</th></tr></thead><tbody>';
        foreach ( $pending as $p ) {
            $spec_terms = wp_get_post_terms( $p->ID, $this->taxonomy );
            $spec = ( ! empty( $spec_terms ) ) ? implode( ', ', wp_list_pluck( $spec_terms, 'name' ) ) : '';
            $locations = get_post_meta( $p->ID, '_mgm_locations', true );
            $locations = is_array( $locations ) ? implode( '; ', $locations ) : '';
            $phone = get_post_meta( $p->ID, '_mgm_phone', true );
            $date = get_post_time( 'F j, Y', false, $p );
            $approve_url = wp_nonce_url( add_query_arg( [ 'action' => 'mgm_clinic_approve', 'post' => $p->ID ], admin_url( 'admin.php' ) ), 'mgm_clinic_approve_' . $p->ID );
            $edit_link = get_edit_post_link( $p->ID );
            $trash_link = get_delete_post_link( $p->ID );
            echo '<tr>';
            echo '<td><strong>' . esc_html( $p->post_title ) . '</strong></td>';
            echo '<td>' . esc_html( $spec ) . '</td>';
            echo '<td>' . esc_html( $locations ) . '</td>';
            echo '<td>' . esc_html( $phone ) . '</td>';
            echo '<td>' . esc_html( $date ) . '</td>';
            echo '<td>';
            echo '<a class="button" href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Edit', 'mgm-manager-enhanced' ) . '</a> ';
            echo '<a class="button button-primary" href="' . esc_url( $approve_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Approve this clinic?', 'mgm-manager-enhanced' ) ) . '\');">' . esc_html__( 'Approve', 'mgm-manager-enhanced' ) . '</a> ';
            echo '<a class="button" href="' . esc_url( $trash_link ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this application?', 'mgm-manager-enhanced' ) ) . '\');">' . esc_html__( 'Delete', 'mgm-manager-enhanced' ) . '</a>';
            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    private function publish_clinic_with_associated( $clinic_id ) {
        $clinic_id = intval( $clinic_id );
        if ( ! $clinic_id ) {
            return;
        }

        wp_update_post( [ 'ID' => $clinic_id, 'post_status' => 'publish' ] );

        $args = [
            'post_type'   => $this->doctor_cpt,
            'post_status' => [ 'draft', 'pending' ],
            'meta_query'  => [
                [
                    'key'     => '_mgm_added_by_clinic',
                    'value'   => strval( $clinic_id ),
                    'compare' => '=',
                ],
            ],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ];

        $docs = get_posts( $args );
        if ( empty( $docs ) ) {
            return;
        }

        $clinics = get_posts( $args );
        if ( empty( $clinics ) ) {
            return '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>';
        foreach ( $docs as $doc_id ) {
            wp_update_post( [ 'ID' => intval( $doc_id ), 'post_status' => 'publish' ] );
        }
    }

    public function admin_action_approve_doctor() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        $post_id = isset( $_GET['post'] ) ? intval( wp_unslash( $_GET['post'] ) ) : 0;
        if ( ! $post_id ) wp_die( esc_html__( 'Invalid post', 'mgm-manager-enhanced' ) );
        $nonce = isset( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'mgm_approve_' . $post_id ) ) wp_die( esc_html__( 'Invalid nonce', 'mgm-manager-enhanced' ) );
        wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );
        wp_safe_redirect( admin_url( 'edit.php?post_type=' . $this->doctor_cpt . '&page=mgm_pending_doctors&approved=1' ) );
        exit;
    }

    // When a clinic is approved, also publish any doctors created by that clinic.
    public function admin_action_approve_clinic() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        $post_id = isset( $_GET['post'] ) ? intval( wp_unslash( $_GET['post'] ) ) : 0;
        if ( ! $post_id ) wp_die( esc_html__( 'Invalid post', 'mgm-manager-enhanced' ) );
        $nonce = isset( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'mgm_clinic_approve_' . $post_id ) ) wp_die( esc_html__( 'Invalid nonce', 'mgm-manager-enhanced' ) );

        $this->publish_clinic_with_associated( $post_id );

        wp_safe_redirect( admin_url( 'edit.php?post_type=' . $this->clinic_cpt . '&page=mgm_pending_clinics&approved=1' ) );
        exit;
    }

    public function register_widgets() {
        register_widget( 'MGM_Doctors_Horizontal_Scroll_Widget_Enhanced' );
        register_widget( 'MGM_Clinics_Horizontal_Scroll_Widget_Enhanced' );
    }

    /* ---------------------------
       Settings helpers & control center
       --------------------------- */

    private function load_settings() {
        $defaults = $this->get_default_settings();
        $saved    = get_option( $this->settings_option_key, [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $this->settings = wp_parse_args( $saved, $defaults );

        $accent = isset( $this->settings['accent_color'] ) ? sanitize_hex_color( $this->settings['accent_color'] ) : '';
        if ( $accent ) {
            $this->accent                    = $accent;
            $this->settings['accent_color'] = $accent;
        } else {
            $this->accent                    = $defaults['accent_color'];
            $this->settings['accent_color'] = $defaults['accent_color'];
        }
    }

    private function get_default_settings() {
        return [
            'accent_color'                          => '#20B2AA',
            'clinic_apply_heading'                  => __( 'Apply to Register a Clinic', 'mgm-manager-enhanced' ),
            'clinic_apply_intro'                    => '',
            'clinic_apply_success'                  => __( 'Thank you — your clinic application was received and is pending review. Any doctors you added will be published when the clinic is approved.', 'mgm-manager-enhanced' ),
            'clinic_apply_toast'                    => __( 'Thank you! Your application has been submitted to MGM Clinic.', 'mgm-manager-enhanced' ),
            'clinic_apply_submit_label'             => __( 'Submit Clinic', 'mgm-manager-enhanced' ),
            'clinic_apply_core_fields'              => $this->get_clinic_apply_core_field_defaults(),
            'clinic_apply_form_fields'              => [],
            'clinic_directory_heading'              => __( 'Find a Clinic', 'mgm-manager-enhanced' ),
            'clinic_directory_intro'                => '',
            'clinic_directory_search_placeholder'   => __( 'Search by name, location, specialty or phone...', 'mgm-manager-enhanced' ),
            'clinic_directory_all_specialties'      => __( 'All specialties', 'mgm-manager-enhanced' ),
            'clinic_directory_no_results'           => __( 'No clinics found.', 'mgm-manager-enhanced' ),
            'doctor_directory_heading'              => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_directory_intro'                => '',
            'doctor_directory_search_placeholder'   => __( 'Search by name, clinic, specialty or phone...', 'mgm-manager-enhanced' ),
            'doctor_directory_specialty_placeholder'=> __( 'All Specialties', 'mgm-manager-enhanced' ),
            'doctor_directory_clinic_placeholder'   => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_directory_no_results'           => __( 'No doctors found.', 'mgm-manager-enhanced' ),
            'doctor_list_heading'                   => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_intro'                     => '',
            'doctor_list_search_placeholder'        => __( 'Search for a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_specialty_placeholder'     => __( 'Filter by Specialty', 'mgm-manager-enhanced' ),
            'doctor_list_clinic_placeholder'        => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_list_no_results'                => __( 'No doctors found.', 'mgm-manager-enhanced' ),
        ];
    }

    private function get_clinic_apply_core_field_defaults() {
        return [
            'name' => [
                'label'       => __( 'Clinic name', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Clinic name', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => true,
                'enabled'     => true,
                'locked'      => true,
            ],
            'phone' => [
                'label'       => __( 'Phone', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Primary phone number', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'website' => [
                'label'       => __( 'Website', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'https://example.com', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'specialties' => [
                'heading'        => __( 'Specialties', 'mgm-manager-enhanced' ),
                'description'    => __( 'Choose existing specialties or add new parent specialties for your clinic.', 'mgm-manager-enhanced' ),
                'helper'         => __( 'Select up to 6 specialties that best describe your clinic.', 'mgm-manager-enhanced' ),
                'add_button'     => __( 'Add new specialty', 'mgm-manager-enhanced' ),
                'new_placeholder'=> __( 'New specialty (parent)', 'mgm-manager-enhanced' ),
                'required'       => true,
                'enabled'        => true,
                'locked'         => true,
            ],
            'locations' => [
                'heading'     => __( 'Locations', 'mgm-manager-enhanced' ),
                'description' => __( 'Add each clinic location or branch. Use the button below to include additional addresses.', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Address / branch', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'add_button'  => __( 'Add another location', 'mgm-manager-enhanced' ),
                'required'    => true,
                'enabled'     => true,
            ],
            'short' => [
                'heading'     => __( 'Clinic details', 'mgm-manager-enhanced' ),
                'label'       => __( 'Short description', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Tell us about your clinic, areas of focus, and any unique services.', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'logo' => [
                'label'    => __( 'Logo (optional) JPG/PNG/WEBP ≤ 3MB', 'mgm-manager-enhanced' ),
                'helper'   => '',
                'required' => false,
                'enabled'  => true,
            ],
            'doctors' => [
                'heading'     => __( 'Optional: Add Doctors for this Clinic', 'mgm-manager-enhanced' ),
                'description' => __( 'You may add doctors that belong to this clinic. Their details are optional and will be published automatically when the clinic is approved.', 'mgm-manager-enhanced' ),
                'add_button'  => __( 'Add a Doctor', 'mgm-manager-enhanced' ),
                'enabled'     => true,
            ],
        ];
    }

    private function get_clinic_apply_core_fields() {
        $defaults = $this->get_clinic_apply_core_field_defaults();
        $saved    = $this->get_setting( 'clinic_apply_core_fields' );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $fields = [];
        foreach ( $defaults as $key => $default ) {
            $stored = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : [];
            $field  = $default;

            foreach ( $default as $prop => $prop_default ) {
                if ( 'locked' === $prop ) {
                    $field['locked'] = ! empty( $prop_default );
                    continue;
                }

                if ( in_array( $prop, [ 'required', 'enabled' ], true ) ) {
                    $field[ $prop ] = isset( $stored[ $prop ] ) ? (bool) $stored[ $prop ] : (bool) $prop_default;
                    continue;
                }

                if ( isset( $stored[ $prop ] ) && '' !== $stored[ $prop ] ) {
                    $field[ $prop ] = $stored[ $prop ];
                }
            }

            if ( ! empty( $field['locked'] ) ) {
                $field['enabled']  = true;
                if ( array_key_exists( 'required', $field ) ) {
                    $field['required'] = true;
                }
            }

            $fields[ $key ] = $field;
        }

        return $fields;
    }

    private function get_settings_schema() {
        return [
            'accent_color'                          => 'color',
            'clinic_apply_heading'                  => 'text',
            'clinic_apply_intro'                    => 'html',
            'clinic_apply_success'                  => 'textarea',
            'clinic_apply_toast'                    => 'text',
            'clinic_apply_submit_label'             => 'text',
            'clinic_apply_core_fields'              => 'core_fields',
            'clinic_apply_form_fields'              => 'form_fields',
            'clinic_directory_heading'              => 'text',
            'clinic_directory_intro'                => 'html',
            'clinic_directory_search_placeholder'   => 'text',
            'clinic_directory_all_specialties'      => 'text',
            'clinic_directory_no_results'           => 'text',
            'doctor_directory_heading'              => 'text',
            'doctor_directory_intro'                => 'html',
            'doctor_directory_search_placeholder'   => 'text',
            'doctor_directory_specialty_placeholder'=> 'text',
            'doctor_directory_clinic_placeholder'   => 'text',
            'doctor_directory_no_results'           => 'text',
            'doctor_list_heading'                   => 'text',
            'doctor_list_intro'                     => 'html',
            'doctor_list_search_placeholder'        => 'text',
            'doctor_list_specialty_placeholder'     => 'text',
            'doctor_list_clinic_placeholder'        => 'text',
            'doctor_list_no_results'                => 'text',
        ];
    }

    private function sanitize_settings_input( array $input ) {
        $defaults  = $this->get_default_settings();
        $schema    = $this->get_settings_schema();
        $existing  = wp_parse_args( $this->settings, $defaults );
        $sanitized = $existing;

        foreach ( $schema as $key => $type ) {
            if ( ! array_key_exists( $key, $input ) ) {
                continue;
            }

            $value = $input[ $key ];
            if ( is_array( $value ) && ! in_array( $type, [ 'form_fields', 'core_fields' ], true ) ) {
                $value = '';
            }

            $sanitized[ $key ] = $this->sanitize_setting_value( $type, $value, $defaults[ $key ] );
        }

        return $sanitized;
    }

    private function sanitize_setting_value( $type, $value, $default ) {
        switch ( $type ) {
            case 'color':
                $color = sanitize_hex_color( $value );
                return $color ? $color : $default;
            case 'text':
                $text = sanitize_text_field( $value );
                return '' !== $text ? $text : $default;
            case 'textarea':
                $text = sanitize_textarea_field( $value );
                return '' !== $text ? $text : $default;
            case 'html':
                if ( '' === $value ) {
                    return '';
                }
                return wp_kses_post( $value );
            case 'core_fields':
                $defaults = is_array( $default ) ? $default : [];
                if ( empty( $defaults ) ) {
                    return [];
                }

                if ( is_string( $value ) ) {
                    $decoded = json_decode( wp_unslash( $value ), true );
                } elseif ( is_array( $value ) ) {
                    $decoded = $value;
                } else {
                    $decoded = [];
                }

        $args = [
            'post_type'      => $this->doctor_cpt,
            'post_status'    => 'publish',
            'posts_per_page' => count( $ids ),
            'post__in'       => $ids,
            'orderby'        => 'post__in',
        ];
        $doctors = get_posts( $args );
        if ( empty( $doctors ) ) return '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';
                if ( ! is_array( $decoded ) ) {
                    $decoded = [];
                }

                $sanitized_fields = [];
                foreach ( $defaults as $field_key => $field_defaults ) {
                    if ( ! is_array( $field_defaults ) ) {
                        continue;
                    }

                    $raw_field = isset( $decoded[ $field_key ] ) && is_array( $decoded[ $field_key ] ) ? $decoded[ $field_key ] : [];
                    $sanitized_field = $field_defaults;

                    foreach ( $field_defaults as $prop => $prop_default ) {
                        if ( 'locked' === $prop ) {
                            $sanitized_field['locked'] = ! empty( $prop_default );
                            continue;
                        }

                        if ( in_array( $prop, [ 'required', 'enabled' ], true ) ) {
                            if ( isset( $raw_field[ $prop ] ) ) {
                                $bool_value = filter_var( $raw_field[ $prop ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
                                $sanitized_field[ $prop ] = ( null === $bool_value ) ? (bool) $prop_default : (bool) $bool_value;
                            } else {
                                $sanitized_field[ $prop ] = (bool) $prop_default;
                            }
                            continue;
                        }

                        if ( isset( $raw_field[ $prop ] ) && '' !== $raw_field[ $prop ] ) {
                            $value_to_sanitize = $raw_field[ $prop ];
                            if ( in_array( $prop, [ 'description', 'helper' ], true ) ) {
                                $sanitized_field[ $prop ] = sanitize_textarea_field( $value_to_sanitize );
                            } else {
                                $sanitized_field[ $prop ] = sanitize_text_field( $value_to_sanitize );
                            }
                        }
                    }

                    if ( ! empty( $sanitized_field['locked'] ) ) {
                        $sanitized_field['enabled'] = true;
                        if ( array_key_exists( 'required', $sanitized_field ) ) {
                            $sanitized_field['required'] = true;
                        }
                    }

                    $sanitized_fields[ $field_key ] = $sanitized_field;
                }

                return $sanitized_fields;
            case 'form_fields':
                if ( empty( $value ) ) {
                    return [];
                }

                if ( is_string( $value ) ) {
                    $decoded = json_decode( wp_unslash( $value ), true );
                } else {
                    $decoded = $value;
                }

                if ( ! is_array( $decoded ) ) {
                    return [];
                }

                $allowed_types = [ 'text', 'email', 'tel', 'url', 'textarea', 'select' ];
                $allowed_widths = [ 'full', 'half' ];
                $fields = [];

                foreach ( $decoded as $field ) {
                    if ( ! is_array( $field ) ) {
                        continue;
                    }

                    $label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
                    $key   = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';

                    if ( '' === $label && '' === $key ) {
                        continue;
                    }

                    if ( '' === $key ) {
                        $key = sanitize_key( sanitize_title( $label ) );
                    }

                    if ( '' === $key ) {
                        continue;
                    }

                    $type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';
                    if ( ! in_array( $type, $allowed_types, true ) ) {
                        $type = 'text';
                    }

                    $placeholder = isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '';
                    $helper      = isset( $field['helper'] ) ? sanitize_textarea_field( $field['helper'] ) : '';
                    $required    = ! empty( $field['required'] );
                    $width       = isset( $field['width'] ) ? sanitize_key( $field['width'] ) : 'full';
                    if ( ! in_array( $width, $allowed_widths, true ) ) {
                        $width = 'full';
                    }

                    $options = [];
                    if ( 'select' === $type ) {
                        $raw_options = [];
                        if ( isset( $field['options'] ) ) {
                            if ( is_array( $field['options'] ) ) {
                                $raw_options = $field['options'];
                            } else {
                                $raw_options = explode( "\n", (string) $field['options'] );
                            }
                        }
                        foreach ( $raw_options as $opt ) {
                            $opt = sanitize_text_field( $opt );
                            if ( '' !== $opt ) {
                                $options[] = $opt;
                            }
                        }
                        $options = array_values( array_unique( $options ) );
                    }

                    $fields[] = [
                        'label'       => $label,
                        'key'         => $key,
                        'type'        => $type,
                        'placeholder' => $placeholder,
                        'helper'      => $helper,
                        'required'    => $required,
                        'width'       => $width,
                        'options'     => $options,
                    ];
                }

                return $fields;
            default:
                return is_string( $default ) ? $default : '';
        }
    }

    private function get_setting( $key ) {
        $defaults = $this->get_default_settings();
        if ( empty( $this->settings ) ) {
            $this->load_settings();
        }

        if ( isset( $this->settings[ $key ] ) ) {
            return $this->settings[ $key ];
        }

        return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
    }

    private function render_control_center_notices() {
        $notices = [];

        if ( isset( $_GET['updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Settings saved.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['added'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic added successfully.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic updated.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_deleted'] ) ) {
            $notices[] = [ 'class' => 'warning', 'text' => __( 'Clinic moved to trash.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_approved'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic approved and published.', 'mgm-manager-enhanced' ) ];
        }

        if ( isset( $_GET['error'] ) ) {
            $code = sanitize_key( wp_unslash( $_GET['error'] ) );
            switch ( $code ) {
                case 'missing_title':
                    $message = __( 'Clinic name is required.', 'mgm-manager-enhanced' );
                    break;
                case 'clinic_not_found':
                    $message = __( 'Clinic not found.', 'mgm-manager-enhanced' );
                    break;
                case 'save_failed':
                    $message = __( 'Unable to save clinic. Please try again.', 'mgm-manager-enhanced' );
                    break;
                default:
                    $message = __( 'Action failed. Please try again.', 'mgm-manager-enhanced' );
                    break;
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>';
            $notices[] = [ 'class' => 'error', 'text' => $message ];
        }

        foreach ( $notices as $notice ) {
            $class = 'notice notice-' . $notice['class'] . ' is-dismissible';
            echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
        }
    }

    private function redirect_control_center( array $args = [] ) {
        $allowed_tabs = [ 'shortcodes', 'clinics', 'settings' ];

        if ( isset( $args['tab'] ) ) {
            $tab = sanitize_key( $args['tab'] );
        } elseif ( isset( $_POST['return_tab'] ) ) {
            $tab = sanitize_key( wp_unslash( $_POST['return_tab'] ) );
        } else {
            $tab = 'shortcodes';
        }

        if ( ! in_array( $tab, $allowed_tabs, true ) ) {
            $tab = 'shortcodes';
        }

        $args['tab'] = $tab;

        $url = add_query_arg( array_merge( [ 'page' => 'mgm_manager_control' ], $args ), admin_url( 'admin.php' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function render_control_center() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $allowed_tabs = [ 'shortcodes', 'clinics', 'settings' ];
        $active_tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'shortcodes';
        if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
            $active_tab = 'shortcodes';
        }

        $tabs = [
            'shortcodes' => __( 'Shortcode Text', 'mgm-manager-enhanced' ),
            'clinics'    => __( 'Clinics', 'mgm-manager-enhanced' ),
            'settings'   => __( 'General Settings', 'mgm-manager-enhanced' ),
        ];

        echo '<div class="wrap" id="mgm-control-center">';
        echo '<h1>' . esc_html__( 'MGM Manager Control Center', 'mgm-manager-enhanced' ) . '</h1>';
        echo '<h2 class="nav-tab-wrapper">';
        foreach ( $tabs as $tab_key => $label ) {
            $classes = 'nav-tab' . ( $tab_key === $active_tab ? ' nav-tab-active' : '' );
            $url     = add_query_arg(
                [
                    'page' => 'mgm_manager_control',
                    'tab'  => $tab_key,
                ],
                admin_url( 'admin.php' )
            );
            echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $classes ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</h2>';

        echo '<style>
            #mgm-control-center .mgm-control-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin-top:20px;box-shadow:0 1px 1px rgba(0,0,0,0.04);}
            #mgm-control-center .mgm-control-card h2{margin-top:0;}
            #mgm-control-center .mgm-specialty-checklist{display:flex;flex-wrap:wrap;gap:8px;max-height:220px;overflow:auto;padding:10px;border:1px solid #dcdcde;border-radius:6px;background:#f6f7f7;}
            #mgm-control-center .mgm-specialty-checklist label{display:flex;align-items:center;gap:6px;}
            #mgm-control-center .mgm-control-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}
            #mgm-control-center .mgm-control-columns{display:flex;flex-wrap:wrap;gap:20px;}
            #mgm-control-center .mgm-control-columns .mgm-col{flex:1 1 300px;}
            #mgm-control-center .mgm-form-builder{display:flex;flex-direction:column;gap:16px;margin-top:16px;}
            #mgm-control-center .mgm-form-builder-card{background:#fdfdfd;border:1px solid #dcdcde;border-radius:8px;padding:16px;box-shadow:0 1px 0 rgba(0,0,0,0.02);}
            #mgm-control-center .mgm-form-builder-row{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:12px;}
            #mgm-control-center .mgm-form-builder-row label{flex:1 1 220px;font-weight:600;color:#1d2327;}
            #mgm-control-center .mgm-form-builder-row label input,
            #mgm-control-center .mgm-form-builder-row label textarea,
            #mgm-control-center .mgm-form-builder-row label select{margin-top:6px;width:100%;box-sizing:border-box;}
            #mgm-control-center .mgm-form-builder-row textarea{min-height:64px;}
            #mgm-control-center .mgm-form-builder-row-split label{flex:1 1 180px;}
            #mgm-control-center .mgm-form-builder-required{display:flex;align-items:center;gap:8px;font-weight:600;}
            #mgm-control-center .mgm-form-builder-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:4px;}
            #mgm-control-center .mgm-form-builder-empty{padding:18px;border:1px dashed #c3c4c7;border-radius:6px;text-align:center;color:#646970;font-style:italic;}
            #mgm-control-center .mgm-form-builder-add{margin-top:8px;}
            #mgm-control-center .mgm-core-fields-grid{display:grid;gap:16px;margin-top:18px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));}
            #mgm-control-center .mgm-core-field-card{background:#fdfdfd;border:1px solid #dcdcde;border-radius:8px;padding:16px;box-shadow:0 1px 0 rgba(0,0,0,0.02);display:flex;flex-direction:column;gap:12px;}
            #mgm-control-center .mgm-core-field-card h3{margin:0;font-size:16px;}
            #mgm-control-center .mgm-core-field-card label{font-weight:600;color:#1d2327;display:block;}
            #mgm-control-center .mgm-core-field-card label span{display:block;margin-bottom:6px;}
            #mgm-control-center .mgm-core-field-card input[type="text"],
            #mgm-control-center .mgm-core-field-card textarea{width:100%;box-sizing:border-box;margin-top:4px;}
            #mgm-control-center .mgm-core-field-card textarea{min-height:72px;}
            #mgm-control-center .mgm-core-field-flags{display:flex;flex-wrap:wrap;gap:14px;align-items:center;}
            #mgm-control-center .mgm-core-field-flags label{display:flex;align-items:center;gap:8px;font-weight:600;margin:0;}
            #mgm-control-center .mgm-core-field-note{font-size:12px;color:#646970;margin:0;}
        </style>';

        $this->render_control_center_notices();

        switch ( $active_tab ) {
            case 'clinics':
                $this->render_control_center_clinics_tab();
                break;
            case 'settings':
                $this->render_control_center_settings_tab();
                break;
            case 'shortcodes':
            default:
                $this->render_control_center_shortcodes_tab();
                break;
        }

        echo '</div>';
    }

    /* ---------------------------
       Settings helpers & control center
       --------------------------- */

    public function add_admin_submenus() {
        add_menu_page( __( 'MGM Manager Control Center', 'mgm-manager-enhanced' ), __( 'MGM Manager', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_manager_control', [ $this, 'render_control_center' ], 'dashicons-admin-generic', 56 );
        add_submenu_page( 'mgm_manager_control', __( 'Control Center', 'mgm-manager-enhanced' ), __( 'Control Center', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_manager_control', [ $this, 'render_control_center' ] );

        add_submenu_page( 'edit.php?post_type=' . $this->doctor_cpt, __( 'Pending Doctor Applications', 'mgm-manager-enhanced' ), __( 'Pending Applications', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_pending_doctors', [ $this, 'pending_doctors_page' ] );
        add_submenu_page( 'edit.php?post_type=' . $this->clinic_cpt, __( 'Pending Clinic Applications', 'mgm-manager-enhanced' ), __( 'Pending Applications', 'mgm-manager-enhanced' ), 'manage_options', 'mgm_pending_clinics', [ $this, 'pending_clinics_page' ] );
    private function load_settings() {
        $defaults = $this->get_default_settings();
        $saved    = get_option( $this->settings_option_key, [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $this->settings = wp_parse_args( $saved, $defaults );

        $accent = isset( $this->settings['accent_color'] ) ? sanitize_hex_color( $this->settings['accent_color'] ) : '';
        if ( $accent ) {
            $this->accent                    = $accent;
            $this->settings['accent_color'] = $accent;
        } else {
            $this->accent                    = $defaults['accent_color'];
            $this->settings['accent_color'] = $defaults['accent_color'];
        }
    }

    private function get_default_settings() {
        return [
            'accent_color'                          => '#20B2AA',
            'clinic_apply_heading'                  => __( 'Apply to Register a Clinic', 'mgm-manager-enhanced' ),
            'clinic_apply_intro'                    => '',
            'clinic_apply_success'                  => __( 'Thank you — your clinic application was received and is pending review. Any doctors you added will be published when the clinic is approved.', 'mgm-manager-enhanced' ),
            'clinic_apply_toast'                    => __( 'Thank you! Your application has been submitted to MGM Clinic.', 'mgm-manager-enhanced' ),
            'clinic_apply_submit_label'             => __( 'Submit Clinic', 'mgm-manager-enhanced' ),
            'clinic_directory_heading'              => __( 'Find a Clinic', 'mgm-manager-enhanced' ),
            'clinic_directory_intro'                => '',
            'clinic_directory_search_placeholder'   => __( 'Search by name, location, specialty or phone...', 'mgm-manager-enhanced' ),
            'clinic_directory_all_specialties'      => __( 'All specialties', 'mgm-manager-enhanced' ),
            'clinic_directory_no_results'           => __( 'No clinics found.', 'mgm-manager-enhanced' ),
            'doctor_directory_heading'              => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_directory_intro'                => '',
            'doctor_directory_search_placeholder'   => __( 'Search by name, clinic, specialty or phone...', 'mgm-manager-enhanced' ),
            'doctor_directory_specialty_placeholder'=> __( 'All Specialties', 'mgm-manager-enhanced' ),
            'doctor_directory_clinic_placeholder'   => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_directory_no_results'           => __( 'No doctors found.', 'mgm-manager-enhanced' ),
            'doctor_list_heading'                   => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_intro'                     => '',
            'doctor_list_search_placeholder'        => __( 'Search for a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_specialty_placeholder'     => __( 'Filter by Specialty', 'mgm-manager-enhanced' ),
            'doctor_list_clinic_placeholder'        => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_list_no_results'                => __( 'No doctors found.', 'mgm-manager-enhanced' ),
        ];
    }

    private function get_settings_schema() {
        return [
            'accent_color'                          => 'color',
            'clinic_apply_heading'                  => 'text',
            'clinic_apply_intro'                    => 'html',
            'clinic_apply_success'                  => 'textarea',
            'clinic_apply_toast'                    => 'text',
            'clinic_apply_submit_label'             => 'text',
            'clinic_directory_heading'              => 'text',
            'clinic_directory_intro'                => 'html',
            'clinic_directory_search_placeholder'   => 'text',
            'clinic_directory_all_specialties'      => 'text',
            'clinic_directory_no_results'           => 'text',
            'doctor_directory_heading'              => 'text',
            'doctor_directory_intro'                => 'html',
            'doctor_directory_search_placeholder'   => 'text',
            'doctor_directory_specialty_placeholder'=> 'text',
            'doctor_directory_clinic_placeholder'   => 'text',
            'doctor_directory_no_results'           => 'text',
            'doctor_list_heading'                   => 'text',
            'doctor_list_intro'                     => 'html',
            'doctor_list_search_placeholder'        => 'text',
            'doctor_list_specialty_placeholder'     => 'text',
            'doctor_list_clinic_placeholder'        => 'text',
            'doctor_list_no_results'                => 'text',
        ];
    }

    private function sanitize_settings_input( array $input ) {
        $defaults  = $this->get_default_settings();
        $schema    = $this->get_settings_schema();
        $existing  = wp_parse_args( $this->settings, $defaults );
        $sanitized = $existing;

        foreach ( $schema as $key => $type ) {
            if ( ! array_key_exists( $key, $input ) ) {
                continue;
            }

            $value = $input[ $key ];
            if ( is_array( $value ) ) {
                $value = '';
            }

            $sanitized[ $key ] = $this->sanitize_setting_value( $type, $value, $defaults[ $key ] );
        }

        return $sanitized;
    }

    private function sanitize_setting_value( $type, $value, $default ) {
        switch ( $type ) {
            case 'color':
                $color = sanitize_hex_color( $value );
                return $color ? $color : $default;
            case 'text':
                $text = sanitize_text_field( $value );
                return '' !== $text ? $text : $default;
            case 'textarea':
                $text = sanitize_textarea_field( $value );
                return '' !== $text ? $text : $default;
            case 'html':
                if ( '' === $value ) {
                    return '';
                }
                return wp_kses_post( $value );
            default:
                return is_string( $default ) ? $default : '';
        }
    }

    private function publish_clinic_with_associated( $clinic_id ) {
        $clinic_id = intval( $clinic_id );
        if ( ! $clinic_id ) {
            return;
        }

        wp_update_post( [ 'ID' => $clinic_id, 'post_status' => 'publish' ] );

        $args = [
            'post_type'   => $this->doctor_cpt,
            'post_status' => [ 'draft', 'pending' ],
            'meta_query'  => [
                [
                    'key'     => '_mgm_added_by_clinic',
                    'value'   => strval( $clinic_id ),
                    'compare' => '=',
                ],
            ],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ];

        $docs = get_posts( $args );
        if ( empty( $docs ) ) {
            return;
        }

        foreach ( $docs as $doc_id ) {
            wp_update_post( [ 'ID' => intval( $doc_id ), 'post_status' => 'publish' ] );
        }
    }

    public function admin_action_approve_doctor() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        $post_id = isset( $_GET['post'] ) ? intval( wp_unslash( $_GET['post'] ) ) : 0;
        if ( ! $post_id ) wp_die( esc_html__( 'Invalid post', 'mgm-manager-enhanced' ) );
        $nonce = isset( $_GET['_wpnonce'] ) ? wp_unslash( $_GET['_wpnonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'mgm_approve_' . $post_id ) ) wp_die( esc_html__( 'Invalid nonce', 'mgm-manager-enhanced' ) );
        wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ] );
        wp_safe_redirect( admin_url( 'edit.php?post_type=' . $this->doctor_cpt . '&page=mgm_pending_doctors&approved=1' ) );
        exit;
    private function get_setting( $key ) {
        $defaults = $this->get_default_settings();
        if ( empty( $this->settings ) ) {
            $this->load_settings();
        }

        if ( isset( $this->settings[ $key ] ) ) {
            return $this->settings[ $key ];
        }

        return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
    }

    private function render_control_center_notices() {
        $notices = [];

        $this->publish_clinic_with_associated( $post_id );

        wp_safe_redirect( admin_url( 'edit.php?post_type=' . $this->clinic_cpt . '&page=mgm_pending_clinics&approved=1' ) );
        exit;
    }

    public function register_widgets() {
        register_widget( 'MGM_Doctors_Horizontal_Scroll_Widget_Enhanced' );
        register_widget( 'MGM_Clinics_Horizontal_Scroll_Widget_Enhanced' );
    }

    /* ---------------------------
       Settings helpers & control center
       --------------------------- */

    private function load_settings() {
        $defaults = $this->get_default_settings();
        $saved    = get_option( $this->settings_option_key, [] );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $this->settings = wp_parse_args( $saved, $defaults );

        $accent = isset( $this->settings['accent_color'] ) ? sanitize_hex_color( $this->settings['accent_color'] ) : '';
        if ( $accent ) {
            $this->accent                    = $accent;
            $this->settings['accent_color'] = $accent;
        } else {
            $this->accent                    = $defaults['accent_color'];
            $this->settings['accent_color'] = $defaults['accent_color'];
        }
    }

    private function get_default_settings() {
        return [
            'accent_color'                          => '#20B2AA',
            'clinic_apply_heading'                  => __( 'Apply to Register a Clinic', 'mgm-manager-enhanced' ),
            'clinic_apply_intro'                    => '',
            'clinic_apply_success'                  => __( 'Thank you — your clinic application was received and is pending review. Any doctors you added will be published when the clinic is approved.', 'mgm-manager-enhanced' ),
            'clinic_apply_toast'                    => __( 'Thank you! Your application has been submitted to MGM Clinic.', 'mgm-manager-enhanced' ),
            'clinic_apply_submit_label'             => __( 'Submit Clinic', 'mgm-manager-enhanced' ),
            'clinic_apply_core_fields'              => $this->get_clinic_apply_core_field_defaults(),
            'clinic_apply_form_fields'              => [],
            'clinic_directory_heading'              => __( 'Find a Clinic', 'mgm-manager-enhanced' ),
            'clinic_directory_intro'                => '',
            'clinic_directory_search_placeholder'   => __( 'Search by name, location, specialty or phone...', 'mgm-manager-enhanced' ),
            'clinic_directory_all_specialties'      => __( 'All specialties', 'mgm-manager-enhanced' ),
            'clinic_directory_no_results'           => __( 'No clinics found.', 'mgm-manager-enhanced' ),
            'doctor_directory_heading'              => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_directory_intro'                => '',
            'doctor_directory_search_placeholder'   => __( 'Search by name, clinic, specialty or phone...', 'mgm-manager-enhanced' ),
            'doctor_directory_specialty_placeholder'=> __( 'All Specialties', 'mgm-manager-enhanced' ),
            'doctor_directory_clinic_placeholder'   => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_directory_no_results'           => __( 'No doctors found.', 'mgm-manager-enhanced' ),
            'doctor_list_heading'                   => __( 'Find a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_intro'                     => '',
            'doctor_list_search_placeholder'        => __( 'Search for a Doctor', 'mgm-manager-enhanced' ),
            'doctor_list_specialty_placeholder'     => __( 'Filter by Specialty', 'mgm-manager-enhanced' ),
            'doctor_list_clinic_placeholder'        => __( 'All Clinics', 'mgm-manager-enhanced' ),
            'doctor_list_no_results'                => __( 'No doctors found.', 'mgm-manager-enhanced' ),
        ];
    }

    private function get_clinic_apply_core_field_defaults() {
        return [
            'name' => [
                'label'       => __( 'Clinic name', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Clinic name', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => true,
                'enabled'     => true,
                'locked'      => true,
            ],
            'phone' => [
                'label'       => __( 'Phone', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Primary phone number', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'website' => [
                'label'       => __( 'Website', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'https://example.com', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'specialties' => [
                'heading'        => __( 'Specialties', 'mgm-manager-enhanced' ),
                'description'    => __( 'Choose existing specialties or add new parent specialties for your clinic.', 'mgm-manager-enhanced' ),
                'helper'         => __( 'Select up to 6 specialties that best describe your clinic.', 'mgm-manager-enhanced' ),
                'add_button'     => __( 'Add new specialty', 'mgm-manager-enhanced' ),
                'new_placeholder'=> __( 'New specialty (parent)', 'mgm-manager-enhanced' ),
                'required'       => true,
                'enabled'        => true,
                'locked'         => true,
            ],
            'locations' => [
                'heading'     => __( 'Locations', 'mgm-manager-enhanced' ),
                'description' => __( 'Add each clinic location or branch. Use the button below to include additional addresses.', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Address / branch', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'add_button'  => __( 'Add another location', 'mgm-manager-enhanced' ),
                'required'    => true,
                'enabled'     => true,
            ],
            'short' => [
                'heading'     => __( 'Clinic details', 'mgm-manager-enhanced' ),
                'label'       => __( 'Short description', 'mgm-manager-enhanced' ),
                'placeholder' => __( 'Tell us about your clinic, areas of focus, and any unique services.', 'mgm-manager-enhanced' ),
                'helper'      => '',
                'required'    => false,
                'enabled'     => true,
            ],
            'logo' => [
                'label'    => __( 'Logo (optional) JPG/PNG/WEBP ≤ 3MB', 'mgm-manager-enhanced' ),
                'helper'   => '',
                'required' => false,
                'enabled'  => true,
            ],
            'doctors' => [
                'heading'     => __( 'Optional: Add Doctors for this Clinic', 'mgm-manager-enhanced' ),
                'description' => __( 'You may add doctors that belong to this clinic. Their details are optional and will be published automatically when the clinic is approved.', 'mgm-manager-enhanced' ),
                'add_button'  => __( 'Add a Doctor', 'mgm-manager-enhanced' ),
                'enabled'     => true,
            ],
        ];
    }

    private function get_clinic_apply_core_fields() {
        $defaults = $this->get_clinic_apply_core_field_defaults();
        $saved    = $this->get_setting( 'clinic_apply_core_fields' );
        if ( ! is_array( $saved ) ) {
            $saved = [];
        }

        $fields = [];
        foreach ( $defaults as $key => $default ) {
            $stored = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : [];
            $field  = $default;

            foreach ( $default as $prop => $prop_default ) {
                if ( 'locked' === $prop ) {
                    $field['locked'] = ! empty( $prop_default );
                    continue;
                }

                if ( in_array( $prop, [ 'required', 'enabled' ], true ) ) {
                    $field[ $prop ] = isset( $stored[ $prop ] ) ? (bool) $stored[ $prop ] : (bool) $prop_default;
                    continue;
                }

                if ( isset( $stored[ $prop ] ) && '' !== $stored[ $prop ] ) {
                    $field[ $prop ] = $stored[ $prop ];
                }
            }

            if ( ! empty( $field['locked'] ) ) {
                $field['enabled']  = true;
                if ( array_key_exists( 'required', $field ) ) {
                    $field['required'] = true;
                }
            }

            $fields[ $key ] = $field;
        }

        return $fields;
    }

    private function get_settings_schema() {
        return [
            'accent_color'                          => 'color',
            'clinic_apply_heading'                  => 'text',
            'clinic_apply_intro'                    => 'html',
            'clinic_apply_success'                  => 'textarea',
            'clinic_apply_toast'                    => 'text',
            'clinic_apply_submit_label'             => 'text',
            'clinic_apply_core_fields'              => 'core_fields',
            'clinic_apply_form_fields'              => 'form_fields',
            'clinic_directory_heading'              => 'text',
            'clinic_directory_intro'                => 'html',
            'clinic_directory_search_placeholder'   => 'text',
            'clinic_directory_all_specialties'      => 'text',
            'clinic_directory_no_results'           => 'text',
            'doctor_directory_heading'              => 'text',
            'doctor_directory_intro'                => 'html',
            'doctor_directory_search_placeholder'   => 'text',
            'doctor_directory_specialty_placeholder'=> 'text',
            'doctor_directory_clinic_placeholder'   => 'text',
            'doctor_directory_no_results'           => 'text',
            'doctor_list_heading'                   => 'text',
            'doctor_list_intro'                     => 'html',
            'doctor_list_search_placeholder'        => 'text',
            'doctor_list_specialty_placeholder'     => 'text',
            'doctor_list_clinic_placeholder'        => 'text',
            'doctor_list_no_results'                => 'text',
        ];
    }

    private function sanitize_settings_input( array $input ) {
        $defaults  = $this->get_default_settings();
        $schema    = $this->get_settings_schema();
        $existing  = wp_parse_args( $this->settings, $defaults );
        $sanitized = $existing;

        foreach ( $schema as $key => $type ) {
            if ( ! array_key_exists( $key, $input ) ) {
                continue;
            }

            $value = $input[ $key ];
            if ( is_array( $value ) && ! in_array( $type, [ 'form_fields', 'core_fields' ], true ) ) {
                $value = '';
            }

            $sanitized[ $key ] = $this->sanitize_setting_value( $type, $value, $defaults[ $key ] );
        }

        return $sanitized;
    }

    private function sanitize_setting_value( $type, $value, $default ) {
        switch ( $type ) {
            case 'color':
                $color = sanitize_hex_color( $value );
                return $color ? $color : $default;
            case 'text':
                $text = sanitize_text_field( $value );
                return '' !== $text ? $text : $default;
            case 'textarea':
                $text = sanitize_textarea_field( $value );
                return '' !== $text ? $text : $default;
            case 'html':
                if ( '' === $value ) {
                    return '';
                }
                return wp_kses_post( $value );
            case 'core_fields':
                $defaults = is_array( $default ) ? $default : [];
                if ( empty( $defaults ) ) {
                    return [];
                }

                if ( is_string( $value ) ) {
                    $decoded = json_decode( wp_unslash( $value ), true );
                } elseif ( is_array( $value ) ) {
                    $decoded = $value;
                } else {
                    $decoded = [];
                }

                if ( ! is_array( $decoded ) ) {
                    $decoded = [];
                }

                $sanitized_fields = [];
                foreach ( $defaults as $field_key => $field_defaults ) {
                    if ( ! is_array( $field_defaults ) ) {
                        continue;
                    }

                    $raw_field = isset( $decoded[ $field_key ] ) && is_array( $decoded[ $field_key ] ) ? $decoded[ $field_key ] : [];
                    $sanitized_field = $field_defaults;

                    foreach ( $field_defaults as $prop => $prop_default ) {
                        if ( 'locked' === $prop ) {
                            $sanitized_field['locked'] = ! empty( $prop_default );
                            continue;
                        }

                        if ( in_array( $prop, [ 'required', 'enabled' ], true ) ) {
                            if ( isset( $raw_field[ $prop ] ) ) {
                                $bool_value = filter_var( $raw_field[ $prop ], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
                                $sanitized_field[ $prop ] = ( null === $bool_value ) ? (bool) $prop_default : (bool) $bool_value;
                            } else {
                                $sanitized_field[ $prop ] = (bool) $prop_default;
                            }
                            continue;
                        }

                        if ( isset( $raw_field[ $prop ] ) && '' !== $raw_field[ $prop ] ) {
                            $value_to_sanitize = $raw_field[ $prop ];
                            if ( in_array( $prop, [ 'description', 'helper' ], true ) ) {
                                $sanitized_field[ $prop ] = sanitize_textarea_field( $value_to_sanitize );
                            } else {
                                $sanitized_field[ $prop ] = sanitize_text_field( $value_to_sanitize );
                            }
                        }
                    }

                    if ( ! empty( $sanitized_field['locked'] ) ) {
                        $sanitized_field['enabled'] = true;
                        if ( array_key_exists( 'required', $sanitized_field ) ) {
                            $sanitized_field['required'] = true;
                        }
                    }

                    $sanitized_fields[ $field_key ] = $sanitized_field;
                }

                return $sanitized_fields;
            case 'form_fields':
                if ( empty( $value ) ) {
                    return [];
                }

                if ( is_string( $value ) ) {
                    $decoded = json_decode( wp_unslash( $value ), true );
                } else {
                    $decoded = $value;
                }

                if ( ! is_array( $decoded ) ) {
                    return [];
                }

                $allowed_types = [ 'text', 'email', 'tel', 'url', 'textarea', 'select' ];
                $allowed_widths = [ 'full', 'half' ];
                $fields = [];

                foreach ( $decoded as $field ) {
                    if ( ! is_array( $field ) ) {
                        continue;
                    }

                    $label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
                    $key   = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';

                    if ( '' === $label && '' === $key ) {
                        continue;
                    }

                    if ( '' === $key ) {
                        $key = sanitize_key( sanitize_title( $label ) );
                    }

                    if ( '' === $key ) {
                        continue;
                    }

                    $type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';
                    if ( ! in_array( $type, $allowed_types, true ) ) {
                        $type = 'text';
                    }

                    $placeholder = isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '';
                    $helper      = isset( $field['helper'] ) ? sanitize_textarea_field( $field['helper'] ) : '';
                    $required    = ! empty( $field['required'] );
                    $width       = isset( $field['width'] ) ? sanitize_key( $field['width'] ) : 'full';
                    if ( ! in_array( $width, $allowed_widths, true ) ) {
                        $width = 'full';
                    }

                    $options = [];
                    if ( 'select' === $type ) {
                        $raw_options = [];
                        if ( isset( $field['options'] ) ) {
                            if ( is_array( $field['options'] ) ) {
                                $raw_options = $field['options'];
                            } else {
                                $raw_options = explode( "\n", (string) $field['options'] );
                            }
                        }
                        foreach ( $raw_options as $opt ) {
                            $opt = sanitize_text_field( $opt );
                            if ( '' !== $opt ) {
                                $options[] = $opt;
                            }
                        }
                        $options = array_values( array_unique( $options ) );
                    }

                    $fields[] = [
                        'label'       => $label,
                        'key'         => $key,
                        'type'        => $type,
                        'placeholder' => $placeholder,
                        'helper'      => $helper,
                        'required'    => $required,
                        'width'       => $width,
                        'options'     => $options,
                    ];
                }

                return $fields;
            default:
                return is_string( $default ) ? $default : '';
        }
    }

    public function get_setting( $key ) {
        $defaults = $this->get_default_settings();
        if ( empty( $this->settings ) ) {
            $this->load_settings();
        }

        if ( isset( $this->settings[ $key ] ) ) {
            return $this->settings[ $key ];
        }

        return isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
    }

    public function get_accent_color() {
        if ( empty( $this->settings ) ) {
            $this->load_settings();
        }

        if ( ! empty( $this->settings['accent_color'] ) ) {
            return $this->settings['accent_color'];
        }

        return $this->accent;
    }

    private function render_control_center_notices() {
        $notices = [];

        if ( isset( $_GET['updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Settings saved.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['added'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic added successfully.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic updated.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_deleted'] ) ) {
            $notices[] = [ 'class' => 'warning', 'text' => __( 'Clinic moved to trash.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_approved'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic approved and published.', 'mgm-manager-enhanced' ) ];
        }

        if ( isset( $_GET['error'] ) ) {
            $code = sanitize_key( wp_unslash( $_GET['error'] ) );
            switch ( $code ) {
                case 'missing_title':
                    $message = __( 'Clinic name is required.', 'mgm-manager-enhanced' );
                    break;
                case 'clinic_not_found':
                    $message = __( 'Clinic not found.', 'mgm-manager-enhanced' );
                    break;
                case 'save_failed':
                    $message = __( 'Unable to save clinic. Please try again.', 'mgm-manager-enhanced' );
                    break;
                default:
                    $message = __( 'Action failed. Please try again.', 'mgm-manager-enhanced' );
                    break;
            }
            $notices[] = [ 'class' => 'error', 'text' => $message ];
        }

        if ( isset( $_GET['updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Settings saved.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['added'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic added successfully.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_updated'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic updated.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_deleted'] ) ) {
            $notices[] = [ 'class' => 'warning', 'text' => __( 'Clinic moved to trash.', 'mgm-manager-enhanced' ) ];
        }
        if ( isset( $_GET['clinic_approved'] ) ) {
            $notices[] = [ 'class' => 'success', 'text' => __( 'Clinic approved and published.', 'mgm-manager-enhanced' ) ];
        }

        if ( isset( $_GET['error'] ) ) {
            $code = sanitize_key( wp_unslash( $_GET['error'] ) );
            switch ( $code ) {
                case 'missing_title':
                    $message = __( 'Clinic name is required.', 'mgm-manager-enhanced' );
                    break;
                case 'clinic_not_found':
                    $message = __( 'Clinic not found.', 'mgm-manager-enhanced' );
                    break;
                case 'save_failed':
                    $message = __( 'Unable to save clinic. Please try again.', 'mgm-manager-enhanced' );
                    break;
                default:
                    $message = __( 'Action failed. Please try again.', 'mgm-manager-enhanced' );
                    break;
            }
            $notices[] = [ 'class' => 'error', 'text' => $message ];
        }

        foreach ( $notices as $notice ) {
            $class = 'notice notice-' . $notice['class'] . ' is-dismissible';
            echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
        }
    }

    private function redirect_control_center( array $args = [] ) {
        $allowed_tabs = [ 'shortcodes', 'clinics', 'settings' ];

        if ( isset( $args['tab'] ) ) {
            $tab = sanitize_key( $args['tab'] );
        } elseif ( isset( $_POST['return_tab'] ) ) {
            $tab = sanitize_key( wp_unslash( $_POST['return_tab'] ) );
        } else {
            $tab = 'shortcodes';
        }

        if ( ! in_array( $tab, $allowed_tabs, true ) ) {
            $tab = 'shortcodes';
        }

        $args['tab'] = $tab;

        $url = add_query_arg( array_merge( [ 'page' => 'mgm_manager_control' ], $args ), admin_url( 'admin.php' ) );
        wp_safe_redirect( $url );
        exit;
    }

    public function render_control_center() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized', 'mgm-manager-enhanced' ) );
        }

        $allowed_tabs = [ 'shortcodes', 'clinics', 'settings' ];
        $active_tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'shortcodes';
        if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
            $active_tab = 'shortcodes';
        }

        $tabs = [
            'shortcodes' => __( 'Shortcode Text', 'mgm-manager-enhanced' ),
            'clinics'    => __( 'Clinics', 'mgm-manager-enhanced' ),
            'settings'   => __( 'General Settings', 'mgm-manager-enhanced' ),
        ];

        echo '<div class="wrap" id="mgm-control-center">';
        echo '<h1>' . esc_html__( 'MGM Manager Control Center', 'mgm-manager-enhanced' ) . '</h1>';
        echo '<h2 class="nav-tab-wrapper">';
        foreach ( $tabs as $tab_key => $label ) {
            $classes = 'nav-tab' . ( $tab_key === $active_tab ? ' nav-tab-active' : '' );
            $url     = add_query_arg(
                [
                    'page' => 'mgm_manager_control',
                    'tab'  => $tab_key,
                ],
                admin_url( 'admin.php' )
            );
            echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $classes ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</h2>';

        echo '<style>
            #mgm-control-center .mgm-control-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;margin-top:20px;box-shadow:0 1px 1px rgba(0,0,0,0.04);}
            #mgm-control-center .mgm-control-card h2{margin-top:0;}
            #mgm-control-center .mgm-specialty-checklist{display:flex;flex-wrap:wrap;gap:8px;max-height:220px;overflow:auto;padding:10px;border:1px solid #dcdcde;border-radius:6px;background:#f6f7f7;}
            #mgm-control-center .mgm-specialty-checklist label{display:flex;align-items:center;gap:6px;}
            #mgm-control-center .mgm-control-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;}
            #mgm-control-center .mgm-control-columns{display:flex;flex-wrap:wrap;gap:20px;}
            #mgm-control-center .mgm-control-columns .mgm-col{flex:1 1 300px;}
            #mgm-control-center .mgm-form-builder{display:flex;flex-direction:column;gap:16px;margin-top:16px;}
            #mgm-control-center .mgm-form-builder-card{background:#fdfdfd;border:1px solid #dcdcde;border-radius:8px;padding:16px;box-shadow:0 1px 0 rgba(0,0,0,0.02);}
            #mgm-control-center .mgm-form-builder-row{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:12px;}
            #mgm-control-center .mgm-form-builder-row label{flex:1 1 220px;font-weight:600;color:#1d2327;}
            #mgm-control-center .mgm-form-builder-row label input,
            #mgm-control-center .mgm-form-builder-row label textarea,
            #mgm-control-center .mgm-form-builder-row label select{margin-top:6px;width:100%;box-sizing:border-box;}
            #mgm-control-center .mgm-form-builder-row textarea{min-height:64px;}
            #mgm-control-center .mgm-form-builder-row-split label{flex:1 1 180px;}
            #mgm-control-center .mgm-form-builder-required{display:flex;align-items:center;gap:8px;font-weight:600;}
            #mgm-control-center .mgm-form-builder-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:4px;}
            #mgm-control-center .mgm-form-builder-empty{padding:18px;border:1px dashed #c3c4c7;border-radius:6px;text-align:center;color:#646970;font-style:italic;}
            #mgm-control-center .mgm-form-builder-add{margin-top:8px;}
            #mgm-control-center .mgm-core-fields-grid{display:grid;gap:16px;margin-top:18px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));}
            #mgm-control-center .mgm-core-field-card{background:#fdfdfd;border:1px solid #dcdcde;border-radius:8px;padding:16px;box-shadow:0 1px 0 rgba(0,0,0,0.02);display:flex;flex-direction:column;gap:12px;}
            #mgm-control-center .mgm-core-field-card h3{margin:0;font-size:16px;}
            #mgm-control-center .mgm-core-field-card label{font-weight:600;color:#1d2327;display:block;}
            #mgm-control-center .mgm-core-field-card label span{display:block;margin-bottom:6px;}
            #mgm-control-center .mgm-core-field-card input[type="text"],
            #mgm-control-center .mgm-core-field-card textarea{width:100%;box-sizing:border-box;margin-top:4px;}
            #mgm-control-center .mgm-core-field-card textarea{min-height:72px;}
            #mgm-control-center .mgm-core-field-flags{display:flex;flex-wrap:wrap;gap:14px;align-items:center;}
            #mgm-control-center .mgm-core-field-flags label{display:flex;align-items:center;gap:8px;font-weight:600;margin:0;}
            #mgm-control-center .mgm-core-field-note{font-size:12px;color:#646970;margin:0;}
        </style>';

        $this->render_control_center_notices();

        switch ( $active_tab ) {
            case 'clinics':
                $this->render_control_center_clinics_tab();
                break;
            case 'settings':
                $this->render_control_center_settings_tab();
                break;
            case 'shortcodes':
            default:
                $this->render_control_center_shortcodes_tab();
                break;
        }

        echo '</div>';
    }

    /* ---------------------------
       Helper: ensure [mgm_find_doctor_list] page exists (admin-only)
       --------------------------- */
    public function ensure_doctor_list_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $page_title = 'Find a Doctor List';
        $shortcode_snippet = '[mgm_find_doctor_list]';

        if ( get_page_by_title( $page_title, OBJECT, 'page' ) ) {
            return;
        }

        $pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => [ 'publish', 'draft' ],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ] );

        if ( ! empty( $pages ) ) {
            foreach ( $pages as $pid ) {
                $content = get_post_field( 'post_content', $pid );
                if ( stripos( $content, $shortcode_snippet ) !== false ) {
                    return;
                }
            }
        }

        wp_insert_post( [
            'post_title'   => $page_title,
            'post_name'    => sanitize_title( $page_title ),
            'post_content' => $shortcode_snippet,
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ] );
    }

    /**
     * Enforce the maximum number of specialties allowed on a clinic.
     * Keeps the first N unique term IDs and returns the trimmed list.
     *
     * @param array $term_ids
     * @return array
     */
    private function enforce_clinic_specialty_limit( array $term_ids ) {
        $term_ids = array_values( array_unique( array_map( 'intval', $term_ids ) ) );
        if ( count( $term_ids ) > self::MAX_SPECIALTIES_PER_CLINIC ) {
            return array_slice( $term_ids, 0, self::MAX_SPECIALTIES_PER_CLINIC );
        }
        return $term_ids;
    }
}

endif; // class_exists guard

/* ---------------------------
   Widgets
   --------------------------- */

if ( ! class_exists( 'MGM_Doctors_Horizontal_Scroll_Widget_Enhanced' ) ) :
class MGM_Doctors_Horizontal_Scroll_Widget_Enhanced extends WP_Widget {
    private $post_type = 'mgm_doctor';
    public function __construct() {
        parent::__construct( 'mgm_doctors_horizontal_scroll_enh', 'MGM Doctors Horizontal Scroll (Enhanced)', [ 'description' => __( 'Display selected doctors in a horizontal scrollable list (use shortcode [mgm_doctors_scroll ids="1,2,3"]).', 'mgm-manager-enhanced' ) ] );
    }
    public function widget( $args, $instance ) {
        echo $args['before_widget'];
        $selected_ids = ! empty( $instance['selected_doctors'] ) ? (array) $instance['selected_doctors'] : [];
        $per_view_desktop = ! empty( $instance['per_view_desktop'] ) ? intval($instance['per_view_desktop']) : 3;
        $per_view_tablet  = ! empty( $instance['per_view_tablet'] ) ? intval($instance['per_view_tablet']) : 2;
        $per_view_mobile  = ! empty( $instance['per_view_mobile'] ) ? intval($instance['per_view_mobile']) : 1;

        if ( empty( $selected_ids ) ) {
            echo '<p>' . esc_html__( 'No doctors selected.', 'mgm-manager-enhanced' ) . '</p>';
            echo $args['after_widget'];
            return;
        }
        $query_args = [ 'post_type'=>$this->post_type,'post_status'=>'publish','posts_per_page'=>count($selected_ids),'post__in'=>$selected_ids,'orderby'=>'post__in' ];
        $doctors = get_posts( $query_args );
        if ( empty( $doctors ) ) {
            $message = $this->get_plugin_setting( 'doctor_directory_no_results', __( 'No doctors found.', 'mgm-manager-enhanced' ) );
            echo '<p>' . esc_html( $message ) . '</p>';
            echo $args['after_widget'];
            return;
        }
        if ( empty( $doctors ) ) { echo '<p>' . esc_html( $this->get_setting( 'doctor_directory_no_results' ) ) . '</p>'; echo $args['after_widget']; return; }

        $data_attrs = sprintf( 'data-desktop="%d" data-tablet="%d" data-mobile="%d" data-auto="1" data-auto-speed="42"', $per_view_desktop, $per_view_tablet, $per_view_mobile );

        echo '<div class="mgm-horizontal-scroll-wrapper mgm-scroll-widget" role="list" ' . $data_attrs . '>';
        foreach ( $doctors as $doc ) {
            $thumb = has_post_thumbnail( $doc->ID ) ? get_the_post_thumbnail( $doc->ID, 'mgm-doctor-medium' ) : '';
            echo '<div class="mgm-horizontal-doctor-card" role="listitem" style="text-decoration:none;color:inherit;width:260px;">';
            if ( $thumb ) {
                echo '<div class="mgm-horizontal-doctor-photo">'.$thumb.'</div>';
            }
            echo '<div style="padding:10px;"><h3 style="margin:0;font-weight:700;">'.esc_html($doc->post_title).'</h3></div></div>';
        }
        echo '</div>';

        echo '<style>
            .mgm-scroll-widget .mgm-horizontal-doctor-card{flex:0 0 auto;}
            @media(min-width:1000px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / '. $per_view_desktop .' - 12px);} }
            @media(min-width:600px) and (max-width:999px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / '. $per_view_tablet .' - 12px);} }
            @media(max-width:599px){ .mgm-scroll-widget .mgm-horizontal-doctor-card{ width:calc(100% / '. $per_view_mobile .' - 12px);} }
        </style>';

        echo $args['after_widget'];
    }
    public function form( $instance ) {
        $selected_doctors = ! empty( $instance['selected_doctors'] ) ? (array) $instance['selected_doctors'] : [];
        $per_view_desktop = ! empty( $instance['per_view_desktop'] ) ? intval($instance['per_view_desktop']) : 3;
        $per_view_tablet  = ! empty( $instance['per_view_tablet'] ) ? intval($instance['per_view_tablet']) : 2;
        $per_view_mobile  = ! empty( $instance['per_view_mobile'] ) ? intval($instance['per_view_mobile']) : 1;
        $all_doctors = get_posts( [ 'post_type'=>'mgm_doctor','posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC','post_status'=>'publish' ] );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('selected_doctors') ); ?>"><?php esc_html_e( 'Select Doctors:', 'mgm-manager-enhanced' ); ?></label>
            <div style="max-height:200px;overflow:auto;border:1px solid #e9eef0;padding:6px;border-radius:6px;">
                <?php foreach ( $all_doctors as $d ) {
                    $checked = in_array($d->ID,$selected_doctors, true) ? 'checked' : '';
                    echo '<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="'.esc_attr( $this->get_field_name('selected_doctors') ).'[]" value="'.esc_attr($d->ID).'" '.$checked.'> '.esc_html($d->post_title).'</label>';
                } ?>
            </div>
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Desktop:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_desktop') ); ?>" value="<?php echo esc_attr( $per_view_desktop ); ?>">
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Tablet:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_tablet') ); ?>" value="<?php echo esc_attr( $per_view_tablet ); ?>">
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Mobile:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_mobile') ); ?>" value="<?php echo esc_attr( $per_view_mobile ); ?>">
        </p>
        <?php
    }
    public function update( $new, $old ) {
        $instance = [];
        $instance['selected_doctors'] = ! empty( $new['selected_doctors'] ) && is_array( $new['selected_doctors'] ) ? array_map('intval',$new['selected_doctors']) : [];
        $instance['per_view_desktop'] = isset($new['per_view_desktop']) ? intval($new['per_view_desktop']) : 3;
        $instance['per_view_tablet']  = isset($new['per_view_tablet']) ? intval($new['per_view_tablet']) : 2;
        $instance['per_view_mobile']  = isset($new['per_view_mobile']) ? intval($new['per_view_mobile']) : 1;
        return $instance;
    }

    private function get_plugin_setting( $key, $default = '' ) {
        global $mgm_manager_enhanced_instance;

        if ( isset( $mgm_manager_enhanced_instance ) && is_object( $mgm_manager_enhanced_instance ) && method_exists( $mgm_manager_enhanced_instance, 'get_setting' ) ) {
            $value = $mgm_manager_enhanced_instance->get_setting( $key );
            if ( '' !== $value ) {
                return $value;
            }
        }

        $options = get_option( 'mgm_manager_settings', [] );
        if ( is_array( $options ) && array_key_exists( $key, $options ) && '' !== $options[ $key ] ) {
            return $options[ $key ];
        }

        return $default;
    }
}
endif;

if ( ! class_exists( 'MGM_Clinics_Horizontal_Scroll_Widget_Enhanced' ) ) :
class MGM_Clinics_Horizontal_Scroll_Widget_Enhanced extends WP_Widget {
    private $post_type = 'mgm_clinic';
    public function __construct() {
        parent::__construct( 'mgm_clinics_horizontal_scroll_enh', 'MGM Clinics Horizontal Scroll (Enhanced)', [ 'description' => __( 'Display selected clinics in a horizontal scrollable list. Use shortcode [mgm_clinics_scroll ids=\"1,2,3\"] in Elementor if you prefer.', 'mgm-manager-enhanced' ) ] );
    }
    public function widget( $args, $instance ) {
        echo $args['before_widget'];
        $selected_ids = ! empty( $instance['selected_clinics'] ) ? (array) $instance['selected_clinics'] : [];
        $per_view_desktop = ! empty( $instance['per_view_desktop'] ) ? intval($instance['per_view_desktop']) : 3;
        $per_view_tablet  = ! empty( $instance['per_view_tablet'] ) ? intval($instance['per_view_tablet']) : 2;
        $per_view_mobile  = ! empty( $instance['per_view_mobile'] ) ? intval($instance['per_view_mobile']) : 1;

        if ( empty( $selected_ids ) ) {
            echo '<p>' . esc_html__( 'No clinics selected.', 'mgm-manager-enhanced' ) . '</p>';
            echo $args['after_widget'];
            return;
        }
        $query_args = [ 'post_type'=>$this->post_type,'post_status'=>'publish','posts_per_page'=>count($selected_ids),'post__in'=>$selected_ids,'orderby'=>'post__in' ];
        $clinics = get_posts( $query_args );
        if ( empty( $clinics ) ) {
            $message = $this->get_plugin_setting( 'clinic_directory_no_results', __( 'No clinics found.', 'mgm-manager-enhanced' ) );
            echo '<p>' . esc_html( $message ) . '</p>';
            echo $args['after_widget'];
            return;
        }
        if ( empty( $clinics ) ) { echo '<p>' . esc_html( $this->get_setting( 'clinic_directory_no_results' ) ) . '</p>'; echo $args['after_widget']; return; }

        $data_attrs = sprintf( 'data-desktop="%d" data-tablet="%d" data-mobile="%d" data-auto="1" data-auto-speed="42"', $per_view_desktop, $per_view_tablet, $per_view_mobile );

        // Prefer doctor list page for links
        $doctor_list_page = get_page_by_title( 'Find a Doctor List' );
        $doctor_page = $doctor_list_page ? $doctor_list_page : get_page_by_title( 'Find a Doctor' );
        $doctor_page_link = $doctor_page ? get_permalink( $doctor_page ) : add_query_arg( [], home_url( '/' ) );

        echo '<div class="mgm-horizontal-scroll-wrapper mgm-scroll-widget" role="list" ' . $data_attrs . '>';
        foreach ( $clinics as $clinic ) {
            $clinic_slug = get_post_field( 'post_name', $clinic->ID );
            $permalink = esc_url( add_query_arg( [ 'clinic' => $clinic->ID, 'clinic_slug' => $clinic_slug ], $doctor_page_link ) );
            $logo = has_post_thumbnail( $clinic->ID ) ? get_the_post_thumbnail( $clinic->ID, 'mgm-clinic-small', ['style'=>'width:64px;height:64px;object-fit:cover;border-radius:8px;display:block;'] ) : '';
            $website = get_post_meta( $clinic->ID, '_mgm_website', true );
            $website_host = $website ? esc_html( parse_url( $website, PHP_URL_HOST ) ?: $website ) : '';
            echo '<div class="mgm-horizontal-clinic-card" role="listitem" tabindex="0" aria-label="'.esc_attr(get_the_title($clinic->ID)).'" style="width:260px;">';
            if ( $logo ) {
                echo '<a href="'.esc_url($permalink).'" class="mgm-horizontal-clinic-logo" title="'.esc_attr(get_the_title($clinic->ID)).'">'.$logo.'</a>';
            }
            echo '<h3 class="mgm-horizontal-clinic-name" title="'.esc_attr(get_the_title($clinic->ID)).'">'.esc_html(get_the_title($clinic->ID)).'</h3>';
            if ( $website_host ) {
                echo '<div class="mgm-horizontal-clinic-website" title="'.esc_attr($website_host).'"><a href="'.esc_url($website).'" target="_blank" rel="noopener noreferrer">'.esc_html($website_host).'</a></div>';
            }
            echo '<div class="mgm-horizontal-clinic-actions"><a class="mgm-doctors-link" href="'.esc_url($permalink).'" style="background:transparent;border:none;color:'.esc_attr($this->get_accent()).';font-weight:700;font-size:13px;text-decoration:none;padding:6px 8px;border-radius:6px;">'.esc_html__( 'Doctors', 'mgm-manager-enhanced' ).'</a></div>';
            echo '</div>';
        }

        echo '</div>';

        echo '<style>
            .mgm-scroll-widget .mgm-horizontal-clinic-card{flex:0 0 auto;}
            @media(min-width:1000px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / '. $per_view_desktop .' - 12px);} }
            @media(min-width:600px) and (max-width:999px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / '. $per_view_tablet .' - 12px);} }
            @media(max-width:599px){ .mgm-scroll-widget .mgm-horizontal-clinic-card{ width:calc(100% / '. $per_view_mobile .' - 12px);} }
            .mgm-horizontal-scroll-wrapper { -ms-overflow-style: none; scrollbar-width: none; }
            .mgm-horizontal-scroll-wrapper::-webkit-scrollbar { height: 0; width: 0; display: none; }
            .mgm-horizontal-clinic-name { color:#000 !important; }
            .mgm-horizontal-clinic-website a { color:#000 !important; }
        </style>';

        echo $args['after_widget'];
    }
    public function form( $instance ) {
        $selected_clinics = ! empty( $instance['selected_clinics'] ) ? (array) $instance['selected_clinics'] : [];
        $per_view_desktop = ! empty( $instance['per_view_desktop'] ) ? intval($instance['per_view_desktop']) : 3;
        $per_view_tablet  = ! empty( $instance['per_view_tablet'] ) ? intval($instance['per_view_tablet']) : 2;
        $per_view_mobile  = ! empty( $instance['per_view_mobile'] ) ? intval($instance['per_view_mobile']) : 1;
        $all_clinics = get_posts( [ 'post_type'=>'mgm_clinic','posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC','post_status'=>'publish' ] );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('selected_clinics') ); ?>"><?php esc_html_e( 'Select Clinics:', 'mgm-manager-enhanced' ); ?></label>
            <div style="max-height:200px;overflow:auto;border:1px solid #e9eef0;padding:6px;border-radius:6px;">
                <?php foreach ( $all_clinics as $c ) {
                    $checked = in_array($c->ID,$selected_clinics, true) ? 'checked' : '';
                    echo '<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="'.esc_attr( $this->get_field_name('selected_clinics') ).'[]" value="'.esc_attr($c->ID).'" '.$checked.'> '.esc_html($c->post_title).'</label>';
                } ?>
            </div>
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Desktop:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_desktop') ); ?>" value="<?php echo esc_attr( $per_view_desktop ); ?>">
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Tablet:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_tablet') ); ?>" value="<?php echo esc_attr( $per_view_tablet ); ?>">
        </p>
        <p>
            <label><?php esc_html_e( 'Per view - Mobile:', 'mgm-manager-enhanced' ); ?></label>
            <input type="number" min="1" style="width:100%;" name="<?php echo esc_attr( $this->get_field_name('per_view_mobile') ); ?>" value="<?php echo esc_attr( $per_view_mobile ); ?>">
        </p>
        <?php
    }
    public function update( $new, $old ) {
        $instance = [];
        $instance['selected_clinics'] = ! empty( $new['selected_clinics'] ) && is_array( $new['selected_clinics'] ) ? array_map('intval',$new['selected_clinics']) : [];
        $instance['per_view_desktop'] = isset($new['per_view_desktop']) ? intval($new['per_view_desktop']) : 3;
        $instance['per_view_tablet']  = isset($new['per_view_tablet']) ? intval($new['per_view_tablet']) : 2;
        $instance['per_view_mobile']  = isset($new['per_view_mobile']) ? intval($new['per_view_mobile']) : 1;
        return $instance;
    }

    // helper to expose accent color for inline widget output (keeps it DRY)
    private function get_accent() {
        // Attempt to grab accent from main plugin instance if available
        global $mgm_manager_enhanced_instance;
        if ( isset( $mgm_manager_enhanced_instance ) && is_object( $mgm_manager_enhanced_instance ) && method_exists( $mgm_manager_enhanced_instance, 'get_accent_color' ) ) {
            return esc_attr( $mgm_manager_enhanced_instance->get_accent_color() );
        }
        return '#20B2AA';
    }

    private function get_plugin_setting( $key, $default = '' ) {
        global $mgm_manager_enhanced_instance;

        if ( isset( $mgm_manager_enhanced_instance ) && is_object( $mgm_manager_enhanced_instance ) && method_exists( $mgm_manager_enhanced_instance, 'get_setting' ) ) {
            $value = $mgm_manager_enhanced_instance->get_setting( $key );
            if ( '' !== $value ) {
                return $value;
            }
        }

        $options = get_option( 'mgm_manager_settings', [] );
        if ( is_array( $options ) && array_key_exists( $key, $options ) && '' !== $options[ $key ] ) {
            return $options[ $key ];
        }

        return $default;
    }
}
endif;

/* ---------------------------
   Bootstrap plugin
   --------------------------- */
// Create a global reference (used by widgets to read accent color if needed)
global $mgm_manager_enhanced_instance;
$mgm_manager_enhanced_instance = new MGM_Manager_Enhanced();
