<?php

class Mspecs_Admin {
    public static function init() {
        add_action('admin_init', array('Mspecs_Admin', 'init_settings'));
        add_action('admin_menu', array('Mspecs_Admin', 'admin_menu'));
        add_action('admin_enqueue_scripts', array('Mspecs_Admin', 'enqueue_scripts'));
        add_action('wp_ajax_mspecs_admin_action', array('Mspecs_Admin', 'mspecs_admin_action_request'));

        add_action('add_meta_boxes', array('Mspecs_Admin', 'add_meta_boxes'));

        add_action('admin_notices', array('Mspecs_Admin', 'admin_notices'));
	}

    public static function admin_notices(){
        $screen = get_current_screen();

        if($screen->id === 'settings_page_mspecs'){
            Mspecs_Error_Handler::maybe_display_admin_notices();
        }
    }

    public static function enqueue_scripts($hook){
        if(
            $hook === 'settings_page_mspecs'
            || ($hook === 'post.php' && in_array(get_post_type(), array(
                MSPECS_DEAL_CPT,
                MSPECS_ORG_CPT,
                MSPECS_OFFICE_CPT,
                MSPECS_USER_CPT,
            )))
        ){
            // TODO: Minimize resources
            wp_enqueue_script('mspecs-admin-js', plugins_url('resources/mspecs-admin.js', MSPECS_PLUGIN_FILE), array('jquery'), filemtime(MSPECS_PLUGIN_DIR . 'resources/mspecs-admin.js'));

            wp_enqueue_style('mspecs-admin-css', plugins_url('resources/mspecs-admin.css', MSPECS_PLUGIN_FILE));

            wp_localize_script('mspecs-admin-js', 'mspecs_admin', array(
                'ajax_url' => admin_url('admin-ajax.php'),
            ));
        }
    }

    /*
     *  Settings
     */

    public static function init_settings(){
        register_setting('mspecs', 'mspecs_settings', array(
            'sanitize_callback' => array('Mspecs_Admin', 'sanitize_settings'),
            'default' => array(
                'api_auth_toggle' => '0',
                'api_username' => '',
                'api_password' => '',
                'api_access_token' => '',
                'api_subscriber' => '',
                'api_domain' => 'integration.mspecs.se',
            )
        ));

        add_settings_section('mspecs_api_settings', __('API Settings', 'mspecs'), array('Mspecs_Admin', 'api_settings_section_callback'), 'mspecs');

        add_settings_field('mspecs_api_auth_toggle',__('Auth toggle', 'mspecs'), array('Mspecs_Admin', 'api_auth_toggle_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_username', __('Username', 'mspecs'), array('Mspecs_Admin', 'api_username_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_password', __('Password', 'mspecs'), array('Mspecs_Admin', 'api_password_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_access_token', __('AccessToken', 'mspecs'), array('Mspecs_Admin', 'api_access_token_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_subscriber', __('Subscriber ID', 'mspecs'), array('Mspecs_Admin', 'api_subscriber_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_domain', __('Domain', 'mspecs'), array('Mspecs_Admin', 'api_domain_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_api_secret', __('Webhook secret', 'mspecs'), array('Mspecs_Admin', 'api_secret_callback'), 'mspecs', 'mspecs_api_settings');
        add_settings_field('mspecs_webhook_url', __('Webhook URL', 'mspecs'), array('Mspecs_Admin', 'webhook_url_callback'), 'mspecs', 'mspecs_api_settings');
    }

    public static function sanitize_settings($settings){
        $settings = is_array($settings) ? $settings : array();
        $old_settings = get_option('mspecs_settings');
        $old_settings = is_array($old_settings) ? $old_settings : array();

        // The webhook secret field is read-only and never posted, so keep the stored
        // secret instead of letting a settings save wipe it.
        if(!isset($settings['api_secret'])){
            $settings['api_secret'] = isset($old_settings['api_secret']) ? $old_settings['api_secret'] : '';
        }

        // A subscriber ID belongs to the login it was found for. When the login changes, drop one
        // the new login can't act for, so the next API request finds the right one. Otherwise a
        // basic auth subscriber gets a website app token 403 and its webhooks are rejected.
        $login_keys = array_flip(array('api_access_token', 'api_username', 'api_domain'));
        if(empty($settings['api_subscriber']) || array_intersect_key($settings, $login_keys) == array_intersect_key($old_settings, $login_keys)){
            return $settings;
        }

        // The old MspxToken website token doesn't use one, and it lists the subscribers of every
        // service the organization has, so checking the list would keep the wrong one
        if(strpos(mspecs_get($settings, 'api_access_token', ''), 'MspxToken') === 0){
            $settings['api_subscriber'] = '';
            return $settings;
        }

        require_once(MSPECS_PLUGIN_DIR . 'inc/class.mspecs-api-client.php');
        $client = new Mspecs_Api_Client(
            mspecs_get($settings, 'api_username', ''),
            mspecs_get($settings, 'api_password', ''),
            mspecs_get($settings, 'api_access_token', ''),
            '',
            mspecs_get($settings, 'api_domain', '')
        );
        $subscribers = $client->get_all_subscribers();

        // Keep it if the API can't be asked
        if(!is_wp_error($subscribers) && !in_array($settings['api_subscriber'], array_column($subscribers, 'subscriberId'), true)){
            $settings['api_subscriber'] = '';
        }

        return $settings;
    }

    public static function admin_menu(){
        add_options_page('Mspecs', 'Mspecs', mspecs_admin_capability(), 'mspecs', array('Mspecs_Admin', 'settings_page'));
    }

    public static function settings_page(){
        include(MSPECS_PLUGIN_DIR . 'views/admin-settings.php');
    }

    public static function api_settings_section_callback(){
        echo '<p>
            <h3>Instructions:</h3>
            <a href="https://support.mspecs.se/sv-SE/support/solutions/articles/13000098836-wordpress-plugin-ny-"  target="_blank">READ ME</a>
            <ul>
                <li>Basic auth is deprecated. Use an app token instead: in Mspecs, create a website token under Company settings → Website settings and paste it in AccessToken.</li>
                <li>Subscriber ID is found automatically. Set it only if your login has more than one subscriber.</li>            </ul>
        </p>';
    }

    private static function getAuthToggleSetting() {
        $settings = get_option('mspecs_settings');
        return isset($settings['api_auth_toggle']) ? $settings['api_auth_toggle'] || 0 : 0;
    }

    private static function getHideClassIfEq($val){
        $toggleValue = self::getAuthToggleSetting();
        return $toggleValue == $val ? ' hide_on_load' : '';
    }

    public static function api_auth_toggle_callback(){
        $toggleValue = self::getAuthToggleSetting();
        $html = '<input type="checkbox" id="api_auth_toggle" class="wppd-ui-toggle" name="mspecs_settings[api_auth_toggle]" value="1"' . checked("1", $toggleValue, false ) . '/>';
        $html .= '<label for="auth_toggle_switch"></label>';
        echo $html;
    }

    public static function api_username_callback(){
        $class = 'basic_auth' . self::getHideClassIfEq('0');
        self::display_settings_field('api_username', $class);
    }
    public static function api_password_callback(){
        $class = 'basic_auth' . self::getHideClassIfEq('0');
        self::display_settings_field('api_password', $class, 'password');
    }
    public static function api_subscriber_callback(){
        // Shown for both auth types: an app token with several subscribers needs it set too
        self::display_settings_field('api_subscriber');
    }
    public static function api_access_token_callback(){
        $class = 'token_auth'.self::getHideClassIfEq('1');
        self::display_settings_field('api_access_token', $class);
    }
    public static function api_domain_callback(){
        self::display_settings_field('api_domain');
    }
    public static function api_secret_callback(){
        self::display_settings_field('api_secret', '', 'text', true);
    }
    public static function webhook_url_callback(){
        self::display_settings_field('webhook_url', 'full-width', 'text', Mspecs_Webhook::get_webhook_url());
    }

    private static function display_settings_field($key, $class = '', $type = 'text', $static = false){
        if($static === false || $static === true){
            $settings = get_option('mspecs_settings');
            $value = isset($settings[$key]) ? $settings[$key] : '';
            $full_key = 'mspecs_settings[' . $key . ']';
        }else{
            $value = $static;
        }

        if($static == false): ?>
            <input class="regular-text <?= $class ?>" type="<?= esc_attr($type) ?>" name="<?= esc_attr($full_key) ?>" value="<?= esc_attr( $value ) ?>">
        <?php else: ?>
            <input class="regular-text <?= $class ?>" type="<?= esc_attr($type) ?>" value="<?= esc_attr( $value ) ?>" disabled>
        <?php endif;
    }

    /*
     *  Actions
     */
    public static function get_admin_actions(){
        $actions = array(
            'full_sync' => array(
                'label' => __('Run a full sync', 'mspecs'),
                'callback' => array('Mspecs_Sync_Manager', 'sync_all_deals')
            ),
            'full_resync' => array(
                'label' => __('Delete all data and run sync', 'mspecs'),
                'callback' => array('Mspecs_Sync_Manager', 'full_resync')
            ),
            'generate_webhook_secret' => array(
                'label' => __('Generate webhook secret', 'mspecs'),
                // Run directly instead of queueing, so the page shows the new secret on reload
                'callback' => array(Mspecs::$syncer, 'set_webhook_secret')
            ),
            'delete_all' => array(
                'label' => __('Delete all deals from website', 'mspecs'),
                'callback' => array('Mspecs_Sync_Manager', 'delete_all_deals')
            ),
            'subscriber' => array(
                'label' => __('Sync subscriber details', 'mspecs'),
                'callback' => array('Mspecs_Sync_Manager', 'download_subscriber_details')
            ),
            'delete_subscriber' => array(
                'label' => __('Delete subscriber details', 'mspecs'),
                'callback' => array('Mspecs_Sync_Manager', 'delete_subscriber_details')
            ),
            'test' => array(
                'label' => __('Test', 'mspecs'),
                'callback' => 'mspecs_test',
            ),
        );

        return $actions;
    }

    public static function mspecs_admin_action_request(){
        $action = isset($_POST['actionId']) ? $_POST['actionId'] : false;

        if(
            !current_user_can(mspecs_admin_capability())
            || !$action
            || !wp_verify_nonce($_POST['nonce'], 'mspecs-action-'.$action)
        ){
            wp_send_json_error(null, 403);
            wp_die();
        }

        $actions = self::get_admin_actions();
        if(!isset($actions[$action])){
            wp_send_json_error(null, 400);
            wp_die();
        }

        $response = call_user_func($actions[$action]['callback']);

        if(is_wp_error($response)){
            Mspecs_Error_Handler::set_latest_error($response->get_error_message());
            wp_send_json_error($response, 500);
        }else{
            wp_send_json_success($response, 200);
        }
        wp_die();
    }

    /*
     * Post screen
     */
    public static function add_meta_boxes(){
        add_meta_box( 'mspecs-post-meta', __('Mspecs data', 'mspecs'), array('Mspecs_Admin', 'display_post_meta_box'), array(
            MSPECS_DEAL_CPT,
            MSPECS_ORG_CPT,
            MSPECS_OFFICE_CPT,
            MSPECS_USER_CPT,
        ) );
    }
    public static function display_post_meta_box(){
        include(MSPECS_PLUGIN_DIR . 'views/admin-post-meta.php');
    }
}