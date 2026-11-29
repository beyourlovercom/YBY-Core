<?php
/** Read-only Woo mail settings projection. Never sends mail or writes options. */
if ( ! defined( 'ABSPATH' ) ) exit;

final class YBY_Woo_Email_Settings_Snapshot {
    private const SAFE_FIELDS = array( 'enabled', 'recipient', 'subject', 'heading', 'additional_content', 'email_type', 'subject_paid', 'heading_paid', 'subject_full', 'subject_partial', 'heading_full', 'heading_partial' );

    public static function project( $identities, $emails ) {
        $by_id = array();
        foreach ( $emails as $email ) {
            if ( ! is_object( $email ) || ! isset( $email->id ) ) continue;
            $id = sanitize_key( (string) $email->id );
            if ( '' === $id ) continue;
            if ( isset( $by_id[$id] ) ) return new WP_Error( 'VALIDATION_FAILED', 'Duplicate Woo email identity.', array( 'status' => 409, 'retryable' => false ) );
            $by_id[$id] = $email;
        }
        $items = array();
        foreach ( $identities as $identity ) {
            if ( 'woocommerce' !== ( $identity['provider'] ?? '' ) ) continue;
            $id = $identity['source_id'];
            if ( ! isset( $by_id[$id] ) ) continue;
            $email = $by_id[$id];
            $fields = array();
            $unsupported = array();
            $schema = method_exists( $email, 'get_form_fields' ) ? $email->get_form_fields() : array();
            foreach ( (array) $schema as $key => $field ) {
                if ( ! is_array( $field ) || ! is_string( $key ) ) continue;
                $type = (string) ( $field['type'] ?? 'text' );
                if ( ! in_array( $key, self::SAFE_FIELDS, true ) || ! in_array( $type, array( 'text', 'textarea', 'checkbox', 'select', 'email' ), true ) || ! method_exists( $email, 'get_option' ) ) {
                    $unsupported[] = array( 'key' => sanitize_key( $key ), 'label' => sanitize_text_field( (string) ( $field['title'] ?? $key ) ), 'type' => sanitize_key( $type ) );
                    continue;
                }
                $value = $email->get_option( $key );
                if ( ! is_scalar( $value ) && null !== $value ) continue;
                $options = array();
                foreach ( (array) ( $field['options'] ?? array() ) as $k => $v ) {
                    if ( is_scalar( $v ) ) $options[] = array( 'value' => (string) $k, 'label' => sanitize_text_field( (string) $v ) );
                }
                $fields[] = array( 'key' => $key, 'label' => sanitize_text_field( (string) ( $field['title'] ?? $key ) ), 'type' => $type, 'value' => (string) $value, 'placeholder' => sanitize_text_field( (string) ( $field['placeholder'] ?? '' ) ), 'options' => $options, 'description' => sanitize_text_field( (string) ( $field['description'] ?? '' ) ), 'editable' => false );
            }
            if ( class_exists( 'YBY_Woo_Email_Manager' ) && YBY_Woo_Email_Manager::writable() && YBY_Woo_Email_Manager::native( $identity ) ) {
                foreach ( $fields as &$field ) $field['editable'] = true;
                unset( $field );
            }
            $identity['fields'] = $fields;
            $identity['unsupported_fields'] = $unsupported;
            $identity['revision'] = hash( 'sha256', wp_json_encode( array( $id, $fields, $unsupported, $identity['current_editor'] ) ) );
            $identity['settings_writable'] = !empty($fields[0]['editable']);
            $items[] = $identity;
        }
        return $items;
    }

    public static function read() {
        if ( ! function_exists( 'WC' ) || ! WC() || ! is_object( WC()->mailer() ) ) return new WP_Error( 'PROVIDER_UNAVAILABLE', 'Woo email registry unavailable.', array( 'status' => 503, 'retryable' => true ) );
        require_once __DIR__ . '/class-yby-woo-email-manager.php';
        $registry = new YBY_Email_Template_Registry();
        return self::project( $registry->discover(), WC()->mailer()->get_emails() );
    }
}
