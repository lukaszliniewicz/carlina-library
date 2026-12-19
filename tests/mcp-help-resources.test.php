<?php
/**
 * MCP help-resource splitting and translation guidance deduplication regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$read_resource = static function ( $uri ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'help-resource-' . md5( $uri ),
				'method'  => 'resources/read',
				'params'  => array( 'uri' => $uri ),
			)
		)
	)->get_data()['result']['contents'][0]['text'] ?? '';
};

$resources = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'help-list', 'method' => 'resources/list' ) ) )->get_data()['result']['resources'];
$resources_by_uri = array_column( $resources, null, 'uri' );
foreach ( array( 'free-library://mcp/help', 'free-library://mcp/setup', 'free-library://mcp/files', 'free-library://mcp/catalogue', 'free-library://mcp/translations', 'free-library://api/reference' ) as $uri ) {
	mcp_assert( isset( $resources_by_uri[ $uri ] ), 'The MCP resource list should include ' . $uri . '.' );
}
mcp_assert( false !== strpos( $resources_by_uri['free-library://api/reference']['description'], 'REST-only' ), 'The API reference resource description should mark it as REST-only.' );

$help = $read_resource( 'free-library://mcp/help' );
mcp_assert( strlen( $help ) < 40000, 'The served MCP help guide should be a bounded agent guide rather than the complete manual: ' . strlen( $help ) );
foreach ( array( 'free-library://mcp/setup', 'free-library://mcp/files', 'free-library://mcp/catalogue', 'free-library://mcp/translations', 'free-library://translation/guidance' ) as $topic_uri ) {
	mcp_assert( false !== strpos( $help, $topic_uri ), 'The short MCP guide should name its topic resource ' . $topic_uri . '.' );
}
mcp_assert( false !== strpos( $help, 'library_translation_runs' ) && false === strpos( $help, 'result_problem()' ) && false === strpos( $help, 'fit_packet()' ), 'The MCP guide should point to the shared translation guidance instead of restating its protocol internals.' );

$setup = $read_resource( 'free-library://mcp/setup' );
mcp_assert( false !== strpos( $setup, 'Application Passwords' ) && false !== strpos( $setup, 'server/discover' ) && false !== strpos( $setup, 'OpenCode' ), 'The setup topic should retain authentication, protocol negotiation and client configuration guidance.' );

$files = $read_resource( 'free-library://mcp/files' );
mcp_assert( false !== strpos( $files, 'rename_item_file' ) && false !== strpos( $files, 'attach_staged_epub' ) && false !== strpos( $files, 'EPUB upload over MCP' ) && false !== strpos( $files, 'Durable private PDF import' ), 'The files topic should retain bounded file commands, EPUB upload and private PDF import guidance.' );

$catalogue = $read_resource( 'free-library://mcp/catalogue' );
mcp_assert( false !== strpos( $catalogue, 'Homepage highlights' ) && false !== strpos( $catalogue, 'Bibliographic translation sources' ) && false !== strpos( $catalogue, 'Patch and replacement semantics' ) && false !== strpos( $catalogue, 'Editorial recommendation metadata' ), 'The catalogue topic should retain catalogue configuration and command guidance.' );
foreach ( array( 'params.api="auto"', 'data.provider', '502/503', 'terms_bulk', 'date_end', 'Library author ensure serializes canonical mapping' ) as $contract_term ) {
	mcp_assert( false !== strpos( $catalogue, $contract_term ), 'The catalogue topic should retain the contract discovery guidance term ' . $contract_term . '.' );
}

$translations = $read_resource( 'free-library://mcp/translations' );
mcp_assert( false !== strpos( $translations, 'Translation review' ) && false !== strpos( $translations, 'Localization writes' ) && false !== strpos( $translations, 'free-library://translation/guidance' ), 'The translations topic should retain MCP-specific translation and review guidance and point to the shared guidance.' );

fwrite( STDOUT, "MCP help resource tests passed.\n" );
