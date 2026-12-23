<?php
/**
 * The XML of the reading-app feed.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One element. All text and attribute values are cleaned and escaped on the
 * way out, so stored text cannot break a document.
 */
final class Free_Library_OPDS_XML {
	/**
	 * Child elements and text.
	 *
	 * @var list<self|string>
	 */
	private array $children = array();

	/**
	 * Create an element.
	 *
	 * @param string               $name       Element name, fixed in the code.
	 * @param array<string,string> $attributes Attribute values; names are fixed in the code.
	 * @param string               $text       Text content.
	 */
	public function __construct( private readonly string $name, private readonly array $attributes = array(), string $text = '' ) {
		if ( '' !== $text ) {
			$this->children[] = $text;
		}
	}

	/**
	 * Append a child element and return it.
	 *
	 * @param string               $name       Element name.
	 * @param array<string,string> $attributes Attribute values.
	 * @param string               $text       Text content.
	 * @return self
	 */
	public function add( string $name, array $attributes = array(), string $text = '' ): self {
		$child            = new self( $name, $attributes, $text );
		$this->children[] = $child;
		return $child;
	}

	/**
	 * The document with this element at its root.
	 *
	 * @return string
	 */
	public function document(): string {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $this->render();
	}

	/**
	 * Serialise the element.
	 *
	 * @return string
	 */
	private function render(): string {
		$open = '<' . $this->name;
		foreach ( $this->attributes as $name => $value ) {
			$open .= ' ' . $name . '="' . self::escape( $value ) . '"';
		}
		if ( array() === $this->children ) {
			return $open . '/>';
		}
		$inside = '';
		foreach ( $this->children as $child ) {
			$inside .= $child instanceof self ? $child->render() : self::escape( $child );
		}
		return $open . '>' . $inside . '</' . $this->name . '>';
	}

	/**
	 * Escape a value, dropping what XML 1.0 does not allow.
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function escape( string $value ): string {
		$value = (string) preg_replace( '/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub( $value, 'UTF-8' ) );
		return htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
