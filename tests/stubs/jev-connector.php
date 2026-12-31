<?php
/**
 * A stub of Tribar Connector for TypeSafe Jev
 * (juanlentino/tribar-connector-for-typesafe-jev) for the plugin's tests: the
 * key reads a test switch, ask() records the call and answers from
 * $GLOBALS['__j']['answer'] the way the connector would (a WP_Error carrying
 * the HTTP status in its data, or a Response). A set of questions that its own
 * rule refuses gets that answer, and is not recorded as sent.
 */
namespace JevConnector;

final class Connector {
	const SETTING_NAME = 'connectors_typesafe_api_key';
	public static function get_api_key(): string {
		return (string) ( $GLOBALS['__j']['opt']['sn_typesafe_api_key'] ?? '' );
	}
}

final class Response {
	private array $data;
	public function __construct( array $data ) { $this->data = $data; }
	public function to_array(): array { return $this->data; }
}

/** The cache: a hit when the test sets $GLOBALS['__j']['cache']. What it was asked for is kept, because the key is made of it. */
final class Cache {
	public static function get( array $payload ): ?Response {
		$GLOBALS['__j']['looked_up'] = $payload;
		return ! empty( $GLOBALS['__j']['cache'] ) ? new Response( array() ) : null;
	}
}

/** The connector's rule for a question (its Question::validate_map()): '' or what it answers. */
function refusal( array $questions ): string {
	foreach ( $questions as $id => $q ) {
		if ( ! is_string( $id ) || '' === $id ) { return 'Every question needs a non-empty string id.'; }
		if ( ! is_array( $q ) || ! isset( $q['type'], $q['instructions'] ) ) { return "Question \"$id\" must have a type and instructions."; }
		if ( ! is_string( $q['instructions'] ) || '' === $q['instructions'] ) { return "Question \"$id\" needs instructions as a non-empty string."; }
		if ( ! in_array( $q['type'], array( 'noul', 'choice', 'score' ), true ) ) { return "Question \"$id\" has an unknown type."; }
	}
	return $questions ? '' : 'At least one question is required.';
}

function ask( $state, array $questions, array $args = array() ) {
	if ( '' !== refusal( $questions ) ) { return new \WP_Error( 'jevc_invalid_question', refusal( $questions ) ); }
	$GLOBALS['__j']['calls'][] = array( 'state' => $state, 'questions' => $questions, 'model' => (string) ( $args['model'] ?? '' ) );
	$a = $GLOBALS['__j']['answer'];
	$a = is_callable( $a ) ? $a( array( 'state' => $state, 'questions' => $questions ) ) : $a;
	$code = (int) ( $a['response']['code'] ?? 0 );
	if ( 200 !== $code ) {
		return new \WP_Error( 'jevc_http_' . $code, 'TypeSafe returned HTTP ' . $code . '.', array( 'status' => $code, 'detail' => json_decode( (string) ( $a['body'] ?? '' ), true ) ) );
	}
	$d = json_decode( (string) ( $a['body'] ?? '' ), true );
	return new Response( is_array( $d ) ? $d : array() );
}
