<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('CF7_SHORTCODE_PROTECTION')) {
    class CF7_SHORTCODE_PROTECTION
    {

        /**
         * Your protected shortcode tags
         * Add all shortcode tags you want to protect
         */
        private $protected_shortcodes = [
            'cf7-recordset',
            'cf7-link-field',
            // Add more shortcode tags here
        ];

        public function __construct()
        {
            // Hook into CF7 save process (before save)
            add_filter('wpcf7_save_contact_form', [$this, 'validate_shortcodes'], 10, 3);

            // Hook for AJAX responses
            add_filter('wpcf7_feedback_response', [$this, 'add_ajax_message'], 10, 2);
        }

        /**
         * Validate and restore protected shortcodes if user lacks capability
         */
        public function validate_shortcodes($contact_form, $args, $context)
        {
            // Check if user has permission to modify protected shortcodes
            if (current_user_can('manage_options')) {
                return $contact_form;
            }

            $form_id = $contact_form->id();
            $new_form = $contact_form->prop('form');

            // Get the original form content
            $original_form = '';
            if ($form_id) {
                // Existing form - get previous version
                $old_post = get_post($form_id);
                if ($old_post) {
                    $old_contact_form = wpcf7_contact_form($form_id);
                    $original_form = $old_contact_form->prop('form');
                }
            }

            // Extract protected shortcodes from both versions
            $original_shortcodes = $this->extract_protected_shortcodes($original_form);
            $new_shortcodes = $this->extract_protected_shortcodes($new_form);

            // Check if shortcodes were modified
            $shortcodes_modified = $this->shortcodes_differ($original_shortcodes, $new_shortcodes);

            if ($shortcodes_modified) {
                if (empty($original_form)) {
                    // First time save - remove all protected shortcodes
                    $restored_form = $this->remove_protected_shortcodes($new_form);
                    $this->set_modification_flag('removed');
                } else {
                    // Existing form - restore original shortcodes
                    $restored_form = $this->restore_shortcodes($new_form, $original_shortcodes);
                    $this->set_modification_flag('restored');
                }

                // Update the form content
                $contact_form->set_properties(['form' => $restored_form]);
            }

            return $contact_form;
        }

        /**
         * Extract all protected shortcodes from content
         */
        private function extract_protected_shortcodes($content)
        {
            $shortcodes = [];
            $pattern = get_shortcode_regex($this->protected_shortcodes);

            if (preg_match_all('/' . $pattern . '/s', $content, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    // $match[2] contains the shortcode tag
                    $tag = $match[2];

                    // Store the complete shortcode match
                    if (!isset($shortcodes[$tag])) {
                        $shortcodes[$tag] = [];
                    }

                    // $match[0] contains the entire shortcode
                    $shortcodes[$tag][] = $match[0];
                }
            }

            return $shortcodes;
        }

        /**
         * Check if shortcodes differ between versions
         */
        private function shortcodes_differ($original, $new)
        {
            // Serialize for easy comparison
            return serialize($original) !== serialize($new);
        }

        /**
         * Remove all protected shortcodes from content
         */
        private function remove_protected_shortcodes($content)
        {
            $pattern = get_shortcode_regex($this->protected_shortcodes);
            // Replace matched shortcodes with empty string
            $content = preg_replace('/' . $pattern . '\s*/s', '', $content);
            return $content;
        }

        /**
         * Restore original shortcodes in the new content
         */
        private function restore_shortcodes($new_content, $original_shortcodes)
        {
            // First, remove any new protected shortcodes
            $restored = $this->remove_protected_shortcodes($new_content);

            // Then, append original shortcodes back
            // You may want to customize this logic based on where shortcodes should appear
            foreach ($original_shortcodes as $tag => $instances) {
                foreach ($instances as $shortcode) {
                    // Append at the end (or implement custom positioning logic)
                    $restored .= $shortcode;
                }
            }

            return $restored;
        }

        /**
         * Set a flag for AJAX response
         */
        private function set_modification_flag($action)
        {
            set_transient('cf7_shortcode_modified_' . get_current_user_id(), $action, 60);
        }

        /**
         * Add message to AJAX response
         */
        public function add_ajax_message($response, $result)
        {
            $user_id = get_current_user_id();
            $modification = get_transient('cf7_shortcode_modified_' . $user_id);

            if ($modification) {
                delete_transient('cf7_shortcode_modified_' . $user_id);

                $message = '';
                if ($modification === 'removed') {
                    $message = __('Note: Protected shortcodes were removed. You do not have permission to add these shortcodes.', 'cf7-datasource');
                } elseif ($modification === 'restored') {
                    $message = __('Note: Protected shortcodes were restored to their original state. You do not have permission to modify these shortcodes.', 'cf7-datasource');
                }

                if (!empty($message)) {
                    // Add to response messages
                    if (!isset($response['message'])) {
                        $response['message'] = $message;
                    } else {
                        $response['message'] .= "\n\n" . $message;
                    }

                    // You can also add a custom property
                    $response['shortcode_protection_notice'] = $message;
                }
            }

            return $response;
        }
    }

    // Initialize the protection
    new CF7_SHORTCODE_PROTECTION();
}