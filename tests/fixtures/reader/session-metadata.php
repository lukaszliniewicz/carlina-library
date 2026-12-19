<?php
/** Synthetic metadata from the real controller, for the loopback browser test. */
ob_start();
require dirname( __DIR__, 2 ) . '/reader-delivery-regression.php';
ob_end_clean();
reader_delivery_reset( $owned_reader_item );
$GLOBALS['reader_delivery_current_user'] = 17;
IARF_LMS_Library_Gateway::$allowed_user_id = 17;
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
if ( ! $response instanceof WP_REST_Response ) throw new RuntimeException( 'Fixture metadata failed.' );
echo json_encode( $response->data, JSON_UNESCAPED_SLASHES );
