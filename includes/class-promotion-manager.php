<?php

/**
 * Class HME_Promotion_Manager
 * Quản lý các chức năng liên quan đến Promotions và Discount Codes
 */

// Ngăn chặn truy cập trực tiếp
if (!defined('ABSPATH')) {
    exit;
}

class HME_Promotion_Manager
{

    public function __construct()
    {
        // Không cần thêm hooks ở đây vì đã được handle trong main plugin
    }

    /**
     * AJAX Handler: Lấy danh sách promotions
     */
    public static function ajax_get_promotions()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        // Lấy parameters
        $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
        $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
        $status = isset($_POST['status']) ? sanitize_text_field($_POST['status']) : '';
        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : '';

        // Tạo params cho API
        $params = array(
            'page' => $page,
            'per_page' => $per_page
        );

        if (!empty($status)) {
            $params['status'] = $status;
        }

        if (!empty($search)) {
            $params['search'] = $search;
        }

        if (!empty($type)) {
            $params['type'] = $type;
        }

        // Gọi API
        $response = callApi('promotions', 'GET', $params);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Tạo promotion mới
     */
    public static function ajax_create_promotion()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        // Validate required fields
        $required_fields = ['code', 'title', 'discount_type', 'discount_value', 'start_date', 'end_date'];
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                wp_send_json_error("Field {$field} is required");
                return;
            }
        }

        // Sanitize data
        $promotion_data = array(
            'code' => strtoupper(sanitize_text_field($_POST['code'])),
            'title' => sanitize_text_field($_POST['title']),
            'description' => sanitize_textarea_field($_POST['description'] ?? ''),
            'discount_type' => sanitize_text_field($_POST['discount_type']), // 'percentage', 'fixed', 'free_nights'
            'discount_value' => floatval($_POST['discount_value']),
            'start_date' => sanitize_text_field($_POST['start_date']),
            'end_date' => sanitize_text_field($_POST['end_date']),
            'min_nights' => isset($_POST['min_nights']) ? intval($_POST['min_nights']) : 1,
            'min_amount' => isset($_POST['min_amount']) ? floatval($_POST['min_amount']) : 0,
            'max_discount' => isset($_POST['max_discount']) ? floatval($_POST['max_discount']) : 0,
            'usage_limit' => isset($_POST['usage_limit']) ? intval($_POST['usage_limit']) : 0,
            'usage_per_customer' => isset($_POST['usage_per_customer']) ? intval($_POST['usage_per_customer']) : 1,
            'applicable_room_types' => isset($_POST['applicable_room_types']) ? array_map('intval', $_POST['applicable_room_types']) : [],
            'applicable_days' => isset($_POST['applicable_days']) ? array_map('sanitize_text_field', $_POST['applicable_days']) : [],
            'advance_booking_days' => isset($_POST['advance_booking_days']) ? intval($_POST['advance_booking_days']) : 0,
            'blackout_dates' => isset($_POST['blackout_dates']) ? array_map('sanitize_text_field', $_POST['blackout_dates']) : [],
            'is_active' => isset($_POST['is_active']) ? (bool)$_POST['is_active'] : true,
            'is_combinable' => isset($_POST['is_combinable']) ? (bool)$_POST['is_combinable'] : false
        );

        // Validate promotion data
        $validation_errors = self::validate_promotion_data($promotion_data);
        if (!empty($validation_errors)) {
            wp_send_json_error(implode(', ', $validation_errors));
            return;
        }

        // Gọi API để tạo promotion
        $response = callApi('promotions', 'POST', $promotion_data);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Cập nhật promotion
     */
    public static function ajax_update_promotion()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        if (empty($promotion_id)) {
            wp_send_json_error('Promotion ID is required');
            return;
        }

        // Sanitize data (similar to create but for update)
        $promotion_data = array();

        // Only update fields that are provided
        if (isset($_POST['title'])) {
            $promotion_data['title'] = sanitize_text_field($_POST['title']);
        }

        if (isset($_POST['description'])) {
            $promotion_data['description'] = sanitize_textarea_field($_POST['description']);
        }

        if (isset($_POST['discount_value'])) {
            $promotion_data['discount_value'] = floatval($_POST['discount_value']);
        }

        if (isset($_POST['start_date'])) {
            $promotion_data['start_date'] = sanitize_text_field($_POST['start_date']);
        }

        if (isset($_POST['end_date'])) {
            $promotion_data['end_date'] = sanitize_text_field($_POST['end_date']);
        }

        if (isset($_POST['min_nights'])) {
            $promotion_data['min_nights'] = intval($_POST['min_nights']);
        }

        if (isset($_POST['min_amount'])) {
            $promotion_data['min_amount'] = floatval($_POST['min_amount']);
        }

        if (isset($_POST['max_discount'])) {
            $promotion_data['max_discount'] = floatval($_POST['max_discount']);
        }

        if (isset($_POST['usage_limit'])) {
            $promotion_data['usage_limit'] = intval($_POST['usage_limit']);
        }

        if (isset($_POST['usage_per_customer'])) {
            $promotion_data['usage_per_customer'] = intval($_POST['usage_per_customer']);
        }

        if (isset($_POST['applicable_room_types'])) {
            $promotion_data['applicable_room_types'] = array_map('intval', $_POST['applicable_room_types']);
        }

        if (isset($_POST['applicable_days'])) {
            $promotion_data['applicable_days'] = array_map('sanitize_text_field', $_POST['applicable_days']);
        }

        if (isset($_POST['advance_booking_days'])) {
            $promotion_data['advance_booking_days'] = intval($_POST['advance_booking_days']);
        }

        if (isset($_POST['blackout_dates'])) {
            $promotion_data['blackout_dates'] = array_map('sanitize_text_field', $_POST['blackout_dates']);
        }

        if (isset($_POST['is_active'])) {
            $promotion_data['is_active'] = (bool)$_POST['is_active'];
        }

        if (isset($_POST['is_combinable'])) {
            $promotion_data['is_combinable'] = (bool)$_POST['is_combinable'];
        }

        // Validate if dates are provided
        if (isset($promotion_data['start_date']) && isset($promotion_data['end_date'])) {
            if (strtotime($promotion_data['end_date']) <= strtotime($promotion_data['start_date'])) {
                wp_send_json_error('End date must be after start date');
                return;
            }
        }

        // Gọi API
        $response = callApi("promotions/{$promotion_id}", 'PUT', $promotion_data);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Xóa promotion
     */
    public static function ajax_delete_promotion()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        if (empty($promotion_id)) {
            wp_send_json_error('Promotion ID is required');
            return;
        }

        // Gọi API để xóa promotion
        $response = callApi("promotions/{$promotion_id}", 'DELETE');
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success('Promotion deleted successfully');
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Validate promotion code
     */
    public static function ajax_validate_promotion()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_code = strtoupper(sanitize_text_field($_POST['promotion_code']));
        $booking_data = array(
            'room_type_id' => intval($_POST['room_type_id']),
            'check_in' => sanitize_text_field($_POST['check_in']),
            'check_out' => sanitize_text_field($_POST['check_out']),
            'guests' => intval($_POST['guests']),
            'customer_email' => sanitize_email($_POST['customer_email'] ?? '')
        );

        if (empty($promotion_code)) {
            wp_send_json_error('Promotion code is required');
            return;
        }

        // Gọi API để validate promotion
        $validation_data = array_merge($booking_data, ['promotion_code' => $promotion_code]);
        $response = callApi('promotions/validate', 'POST', $validation_data);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Lấy thống kê sử dụng promotion
     */
    public static function ajax_get_promotion_stats()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        $date_from = sanitize_text_field($_POST['date_from'] ?? '');
        $date_to = sanitize_text_field($_POST['date_to'] ?? '');

        $params = array();

        if ($promotion_id) {
            $params['promotion_id'] = $promotion_id;
        }

        if ($date_from) {
            $params['date_from'] = $date_from;
        }

        if ($date_to) {
            $params['date_to'] = $date_to;
        }

        // Gọi API
        $response = callApi('promotions/stats', 'GET', $params);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Lấy chi tiết promotion
     */
    public static function ajax_get_promotion_detail()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        if (empty($promotion_id)) {
            wp_send_json_error('Promotion ID is required');
            return;
        }

        // Gọi API để lấy chi tiết promotion
        $response = callApi("promotions/{$promotion_id}", 'GET');
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Toggle trạng thái promotion (active/inactive)
     */
    public static function ajax_toggle_promotion_status()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        $status = isset($_POST['status']) ? (bool)$_POST['status'] : true;

        if (empty($promotion_id)) {
            wp_send_json_error('Promotion ID is required');
            return;
        }

        $data = array('is_active' => $status);

        // Gọi API để cập nhật trạng thái
        $response = callApi("promotions/{$promotion_id}/toggle-status", 'PUT', $data);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Duplicate promotion
     */
    public static function ajax_duplicate_promotion()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $promotion_id = intval($_POST['promotion_id']);
        if (empty($promotion_id)) {
            wp_send_json_error('Promotion ID is required');
            return;
        }

        // Gọi API để duplicate promotion
        $response = callApi("promotions/{$promotion_id}/duplicate", 'POST');
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Bulk actions cho promotions
     */
    public static function ajax_bulk_promotion_action()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $action = sanitize_text_field($_POST['action']);
        $promotion_ids = isset($_POST['promotion_ids']) ? array_map('intval', $_POST['promotion_ids']) : [];

        if (empty($action) || empty($promotion_ids)) {
            wp_send_json_error('Action and promotion IDs are required');
            return;
        }

        $allowed_actions = ['delete', 'activate', 'deactivate', 'export'];
        if (!in_array($action, $allowed_actions)) {
            wp_send_json_error('Invalid action');
            return;
        }

        $data = array(
            'action' => $action,
            'promotion_ids' => $promotion_ids
        );

        // Gọi API để thực hiện bulk action
        $response = callApi('promotions/bulk-action', 'POST', $data);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * AJAX Handler: Import promotions từ file CSV/Excel
     */
    public static function ajax_import_promotions()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error('No file uploaded or upload error');
            return;
        }

        $allowed_types = array('text/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        if (!in_array($_FILES['import_file']['type'], $allowed_types)) {
            wp_send_json_error('Invalid file type. Only CSV and Excel files are allowed');
            return;
        }

        // Upload file tạm thời
        $upload = wp_handle_upload($_FILES['import_file'], array('test_form' => false));

        if ($upload && !isset($upload['error'])) {
            // Đọc và parse file
            $file_data = self::parse_import_file($upload['file'], $_FILES['import_file']['type']);

            if ($file_data === false) {
                wp_send_json_error('Error parsing import file');
                return;
            }

            // Gọi API để import
            $response = callApi('promotions/import', 'POST', array('promotions' => $file_data));
            $result = handle_api_response($response);

            // Xóa file tạm
            unlink($upload['file']);

            if ($result['success']) {
                wp_send_json_success($result['data']);
            } else {
                wp_send_json_error($result['message']);
            }
        } else {
            wp_send_json_error($upload['error']);
        }
    }

    /**
     * AJAX Handler: Export promotions ra file CSV
     */
    public static function ajax_export_promotions()
    {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'hme_admin_nonce')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        $filters = array();

        if (isset($_POST['status']) && !empty($_POST['status'])) {
            $filters['status'] = sanitize_text_field($_POST['status']);
        }

        if (isset($_POST['type']) && !empty($_POST['type'])) {
            $filters['type'] = sanitize_text_field($_POST['type']);
        }

        if (isset($_POST['date_from']) && !empty($_POST['date_from'])) {
            $filters['date_from'] = sanitize_text_field($_POST['date_from']);
        }

        if (isset($_POST['date_to']) && !empty($_POST['date_to'])) {
            $filters['date_to'] = sanitize_text_field($_POST['date_to']);
        }

        // Gọi API để export
        $response = callApi('promotions/export', 'POST', $filters);
        $result = handle_api_response($response);

        if ($result['success']) {
            wp_send_json_success($result['data']);
        } else {
            wp_send_json_error($result['message']);
        }
    }

    /**
     * Validate promotion data
     * 
     * @param array $data Promotion data
     * @return array Array of validation errors
     */
    private static function validate_promotion_data($data)
    {
        $errors = array();

        // Validate discount type
        $valid_discount_types = ['percentage', 'fixed', 'free_nights'];
        if (!in_array($data['discount_type'], $valid_discount_types)) {
            $errors[] = 'Invalid discount type';
        }

        // Validate discount value
        if ($data['discount_value'] <= 0) {
            $errors[] = 'Discount value must be greater than 0';
        }

        if ($data['discount_type'] === 'percentage' && $data['discount_value'] > 100) {
            $errors[] = 'Percentage discount cannot be more than 100%';
        }

        // Validate dates
        if (strtotime($data['end_date']) <= strtotime($data['start_date'])) {
            $errors[] = 'End date must be after start date';
        }

        if (strtotime($data['start_date']) < strtotime('today')) {
            $errors[] = 'Start date cannot be in the past';
        }

        // Validate min_nights
        if ($data['min_nights'] < 1) {
            $errors[] = 'Minimum nights must be at least 1';
        }

        // Validate usage limits
        if ($data['usage_limit'] < 0) {
            $errors[] = 'Usage limit cannot be negative';
        }

        if ($data['usage_per_customer'] < 1) {
            $errors[] = 'Usage per customer must be at least 1';
        }

        // Validate advance booking days
        if ($data['advance_booking_days'] < 0) {
            $errors[] = 'Advance booking days cannot be negative';
        }

        // Validate promotion code uniqueness (sẽ được check ở API level)
        if (empty($data['code'])) {
            $errors[] = 'Promotion code is required';
        } elseif (strlen($data['code']) < 3) {
            $errors[] = 'Promotion code must be at least 3 characters';
        }

        return $errors;
    }

    /**
     * Parse import file (CSV/Excel)
     * 
     * @param string $file_path Path to uploaded file
     * @param string $mime_type MIME type of file
     * @return array|false Parsed data or false on error
     */
    private static function parse_import_file($file_path, $mime_type)
    {
        try {
            $data = array();

            if ($mime_type === 'text/csv') {
                // Parse CSV
                if (($handle = fopen($file_path, 'r')) !== false) {
                    $header = fgetcsv($handle); // First row as header

                    while (($row = fgetcsv($handle)) !== false) {
                        if (count($row) === count($header)) {
                            $data[] = array_combine($header, $row);
                        }
                    }
                    fclose($handle);
                }
            } else {
                // Parse Excel (sẽ cần thư viện như PhpSpreadsheet)
                // Tạm thời return false cho Excel
                return false;
            }

            return $data;
        } catch (Exception $e) {
            error_log('Import file parse error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get promotion types
     * 
     * @return array Available promotion types
     */
    public static function get_promotion_types()
    {
        return array(
            'percentage' => 'Percentage Discount',
            'fixed' => 'Fixed Amount Discount',
            'free_nights' => 'Free Nights'
        );
    }

    /**
     * Get promotion statuses
     * 
     * @return array Available promotion statuses
     */
    public static function get_promotion_statuses()
    {
        return array(
            'active' => 'Active',
            'inactive' => 'Inactive',
            'expired' => 'Expired',
            'scheduled' => 'Scheduled'
        );
    }

    /**
     * Format promotion for display
     * 
     * @param array $promotion Promotion data from API
     * @return array Formatted promotion data
     */
    public static function format_promotion_display($promotion)
    {
        $promotion['formatted_discount'] = self::format_discount_value($promotion['discount_type'], $promotion['discount_value']);
        $promotion['formatted_dates'] = date('M j, Y', strtotime($promotion['start_date'])) . ' - ' . date('M j, Y', strtotime($promotion['end_date']));
        $promotion['status_label'] = self::get_status_label($promotion);

        return $promotion;
    }

    /**
     * Format discount value for display
     * 
     * @param string $type Discount type
     * @param float $value Discount value
     * @return string Formatted discount
     */
    private static function format_discount_value($type, $value)
    {
        switch ($type) {
            case 'percentage':
                return $value . '%';
            case 'fixed':
                return '$' . number_format($value, 2);
            case 'free_nights':
                return $value . ' Free Night' . ($value > 1 ? 's' : '');
            default:
                return $value;
        }
    }

    /**
     * Get status label for promotion
     * 
     * @param array $promotion Promotion data
     * @return string Status label
     */
    private static function get_status_label($promotion)
    {
        $now = current_time('timestamp');
        $start = strtotime($promotion['start_date']);
        $end = strtotime($promotion['end_date']);

        if (!$promotion['is_active']) {
            return 'Inactive';
        }

        if ($now < $start) {
            return 'Scheduled';
        }

        if ($now > $end) {
            return 'Expired';
        }

        return 'Active';
    }
}
