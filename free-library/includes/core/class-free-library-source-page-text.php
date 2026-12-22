<?php
/**
 * What the text of a document's first pages says about it.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads language and year from extracted text, and checks claimed details against it.
 *
 * Every answer is cautious: a person notices an empty field and overlooks a wrong one.
 */
final class Free_Library_Source_Page_Text {
	/** Fewest letters for which a script settles the language. */
	const MIN_SCRIPT_LETTERS = 200;
	/** Fewest words for which common words settle it. */
	const MIN_WORDS = 120;
	/** Least share of the words that must be common ones of the winner. */
	const MIN_SHARE = 0.15;
	/** Least lead over the second language, as a part of the winner's count. */
	const MIN_LEAD = 0.2;
	/** Fewest letters for which a name or title that is missing from the text counts against it. */
	const MIN_CHECK_LETTERS = 500;
	/** Common short words of the languages that share a script. */
	const COMMON_WORDS = array(
		'Latin'    => array(
			'en' => 'the of and to in is that it was for with as be by this are which not from or have an but they his her at we you',
			'de' => 'der die das und ist nicht ein eine zu den mit von sich des auf für im dem auch als er sie es an wie oder aber wird werden bei',
			'fr' => 'le la les de des et est un une que qui dans en du pour pas au par sur il elle ce se ne plus avec sont nous vous',
			'es' => 'el la los las de y que en un una es por con no se del al lo su para como más pero sus le ya este',
			'it' => 'il lo la gli le di e che è un una per non in con si del della dei nel alla sono come più ma anche questo',
			'pt' => 'o a os as de e que em um uma é por com não se do da dos das no na para como mais mas ao seu sua',
			'nl' => 'de het een van en is in dat op te zijn niet met voor aan die ook als bij maar om hij ze er wordt worden',
			'pl' => 'w i z na nie się że to do jest o jak po co ale od za przez dla czy jego tak tym być są oraz który',
			'cs' => 'a v na se je že to s z do o k i jako jsou ale pro by jeho tak který která není jsem byl když být',
			'sk' => 'a v na sa je že to s z do o k aj ako sú ale pre by jeho tak ktorý ktorá nie som bol keď byť',
			'hu' => 'a az és hogy nem is egy meg ez volt de el ki be csak még már mint vagy van azt ezt pedig mert',
			'ro' => 'și şi de la în a cu nu o un se că pe din este care mai sau pentru au fost lui sunt ca iar dar',
			'sv' => 'och i att det som en på är av för med till den har inte om ett de han men var jag så sig kan från',
			'da' => 'og i at det som en på er af for med til den har ikke om et de han men var jeg så sig kan fra',
			'nb' => 'og i å det som en på er av for med til den har ikke om et de han men var jeg så seg kan fra',
			'fi' => 'ja on ei se että hän oli mutta kuin ovat tai myös joka sen ole niin kun nyt jos vain mitä tämä',
			'tr' => 've bir bu da de için ile olarak çok daha gibi olan en ne o ama değil her sonra kadar ise',
			'la' => 'et in est non ad ut cum quod qui sed enim autem esse sunt vel atque ac ex quae quam si nec etiam hoc',
			'hr' => 'i je u se na da su za od s ne to kao koji ali što bi iz o po nije ili biti koja sam',
		),
		'Cyrillic' => array(
			'ru' => 'и в не на что с как это но его по из за от все так же она они или был было для если уже только чтобы',
			'uk' => 'і в не на що з як це але його по із за від все так же вона вони або був було для якщо вже тільки щоб та є',
			'bg' => 'и в не на че с как това но му по от за се е да са ще като или бил беше към при този тази те',
			'sr' => 'и у не на да се је су за од са као али што би из о по није или бити која који ће јер',
			'be' => 'і ў не на што з як гэта але яго па за ад усё так жа яна яны або быў было для калі ўжо толькі каб ды',
		),
	);
	/** Languages that share most of their common words with another, which is named second. */
	const SIBLINGS = array(
		'cs' => 'sk',
		'sk' => 'cs',
		'da' => 'nb',
		'nb' => 'da',
		'hr' => 'sr-Latn',
	);
	/** The words that tell such a pair apart. */
	const TELLING_WORDS = array(
		'cs'      => 'se jsou jako pro který která jsem byl když být jen jsme nebo',
		'sk'      => 'sa sú ako pre ktorý ktorá som bol keď byť len sme alebo',
		'da'      => 'af efter nogle blev mig dig hvad noget ud op meget hende',
		'nb'      => 'av etter noen ble meg deg hva noe ut opp mye henne',
		'hr'      => 'prije uvijek također vrijeme svijet gdje dvije lijepo dijete mjesto čovjek tko',
		'sr-Latn' => 'pre uvek takođe vreme svet gde dve lepo dete mesto čovek ko',
	);

	/**
	 * Name the language of a text: by its script where that settles it, else by its common words.
	 *
	 * @param string $text Extracted text.
	 * @return string Two-letter code, or empty when the text does not settle it.
	 */
	public static function language( string $text ): string {
		$text    = mb_strcut( $text, 0, 200000, 'UTF-8' );
		$letters = preg_match_all( '/\p{L}/u', $text );
		if ( $letters < self::MIN_SCRIPT_LETTERS ) {
			return '';
		}
		$share = static function ( string $pattern ) use ( $text, $letters ): float {
			return preg_match_all( $pattern, $text ) / $letters;
		};
		// Japanese mixes kana with Han characters, which Chinese uses alone. Ranges, as the
		// kana scripts also claim punctuation that Chinese uses.
		$kana = $share( '/[\x{3041}-\x{309F}\x{30A1}-\x{30FA}]/u' );
		if ( $kana + $share( '/\p{Han}/u' ) > 0.6 ) {
			if ( $kana > 0.1 ) {
				return 'ja';
			}
			return $kana < 0.01 ? 'zh' : '';
		}
		foreach ( array(
			'ko' => '/\p{Hangul}/u',
			'ka' => '/\p{Georgian}/u',
			'hy' => '/\p{Armenian}/u',
			'th' => '/\p{Thai}/u',
		) as $language => $pattern ) {
			if ( $share( $pattern ) > 0.6 ) {
				return $language;
			}
		}
		// Ancient Greek, Yiddish, Persian and Urdu share a script with the language it would name.
		if ( $share( '/\p{Greek}/u' ) > 0.6 ) {
			return $share( '/[\x{1F00}-\x{1FFF}]/u' ) < 0.02 ? 'el' : '';
		}
		if ( $share( '/\p{Hebrew}/u' ) > 0.6 ) {
			return $share( '/[\x{05F0}-\x{05F2}\x{FB1D}-\x{FB4F}]/u' ) < 0.005 ? 'he' : '';
		}
		if ( $share( '/\p{Arabic}/u' ) > 0.6 ) {
			return $share( '/[پچژگٹڈڑےں]/u' ) < 0.01 ? 'ar' : '';
		}
		foreach ( self::COMMON_WORDS as $script => $table ) {
			if ( $share( "/\\p{{$script}}/u" ) > 0.6 ) {
				return self::by_words( $text, $table );
			}
		}
		return '';
	}

	/**
	 * Find the year of the edition on a copyright page.
	 *
	 * The latest year of the copyright and publication lines. Once there is one, a
	 * later edition may raise it ("Paperback edition 2006"). What a line says of
	 * reprints is left out, as that is not a new edition, and so are lines with a
	 * web address, which date a file rather than the work.
	 *
	 * @param string $text   Extracted text.
	 * @param int    $latest Last year that can be meant: next year.
	 * @return string Four digits, or empty.
	 */
	public static function year( string $text, int $latest ): string {
		$found   = 0;
		$edition = 0;
		foreach ( preg_split( '/\R|\f/u', mb_strcut( $text, 0, 200000, 'UTF-8' ) ) as $line ) {
			// The groups of an ISBN or ISSN can look like years.
			$line = (string) preg_replace( '/\b[ep]?-?IS[BS]N\b[^\p{L}]*|(?<![0-9])97[89](?:[-\x{2010}-\x{2013} ]?[0-9]){10}(?![0-9])/iu', ' ', $line );
			$line = (string) preg_replace( '/(?:re-?print|re-?issued|nachdruck|neudruck|réimpr|reimpr|ristampa|herdruk|dodruk|przedruk|переиздан|перепечат).*$/iu', '', $line );
			// A long line is prose, and so is "(c)" that no year follows: the third point of a list.
			if ( mb_strlen( $line ) > 200 || preg_match( '~https?://|www\.~i', $line ) ) {
				continue;
			}
			$stated = 1 === preg_match( '/©|\bcopyright\b|\(c\)\s*(?:1[4-9]|20)[0-9]{2}|^\W{0,3}(?:(?:this (?:\p{L}+ )?(?:edition|translation) )?(?:first )?published\b|(?:erstmals )?(?:veröffentlicht|erschienen)\b|(?:première )?(?:édition )?publiée?\b|(?:publicado|publicada|pubblicato|publicat|gepubliceerd|opublikowano|опубликовано|издано)\b)/iu', $line );
			if ( ! $stated && ( mb_strlen( $line ) > 80 || ! preg_match( '/\b(?:edition|édition|edición|edizione|ausgabe|auflage|wydanie|издание)\b/iu', $line ) ) ) {
				continue;
			}
			if ( ! preg_match_all( '/(?<![0-9.\/])(?:14[5-9][0-9]|1[5-9][0-9]{2}|20[0-9]{2})(?![0-9]|[.\/][0-9])/', $line, $years ) ) {
				continue;
			}
			foreach ( $years[0] as $year ) {
				if ( (int) $year > $latest ) {
					continue;
				}
				if ( $stated ) {
					$found = max( $found, (int) $year );
				} else {
					$edition = max( $edition, (int) $year );
				}
			}
		}
		if ( $found ) {
			$found = max( $found, $edition );
		}
		return $found ? (string) $found : '';
	}

	/**
	 * Make a text's form for comparing: no case, marks or ligatures, broken words joined.
	 *
	 * @param string $text Any UTF-8 text.
	 * @return string Letters and digits, one space between runs.
	 */
	public static function fold( string $text ): string {
		$text = (string) preg_replace( '/(\p{L})[-\x{00AD}\x{2010}]\h*\R\s*(?=\p{Ll})/u', '$1', $text );
		if ( class_exists( 'Normalizer' ) ) {
			// Compatibility decomposition also takes ligatures apart.
			$text = (string) Normalizer::normalize( $text, Normalizer::FORM_KD );
		} elseif ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		// Marks, and the raised commas of romanisation, which one spelling has and another lacks.
		$text = (string) preg_replace( '/[\p{Mn}\x{00AD}\x{02B9}-\x{02BF}]+/u', '', $text );
		$text = strtr(
			mb_strtolower( $text, 'UTF-8' ),
			array(
				'ß' => 'ss',
				'æ' => 'ae',
				'œ' => 'oe',
				'ø' => 'o',
				'ł' => 'l',
				'đ' => 'd',
			)
		);
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text ) );
	}

	/**
	 * Whether the text is long enough for something missing from it to mean something.
	 *
	 * @param string $folded Folded text.
	 * @return bool
	 */
	public static function can_check( string $folded ): bool {
		return preg_match_all( '/\p{L}/u', $folded ) >= self::MIN_CHECK_LETTERS;
	}

	/**
	 * Whether the longest word of a name is somewhere in the text.
	 *
	 * @param string $folded Folded text.
	 * @param string $name   Person's name.
	 * @return bool
	 */
	public static function names( string $folded, string $name ): bool {
		$longest = '';
		foreach ( explode( ' ', self::fold( $name ) ) as $word ) {
			if ( mb_strlen( $word ) > mb_strlen( $longest ) ) {
				$longest = $word;
			}
		}
		return '' === $longest || self::holds( $folded, $longest );
	}

	/**
	 * Whether at least half of the longer words of a title are somewhere in the text.
	 *
	 * @param string $folded Folded text.
	 * @param string $title  Title.
	 * @return bool
	 */
	public static function shows( string $folded, string $title ): bool {
		$words = array_filter( explode( ' ', self::fold( $title ) ), static fn( string $word ): bool => '' !== $word );
		$long  = array_filter( $words, static fn( string $word ): bool => mb_strlen( $word ) >= 4 );
		$words = $long ? $long : $words;
		$found = array_filter( $words, static fn( string $word ): bool => self::holds( $folded, $word ) );
		return 2 * count( $found ) >= count( $words );
	}

	/**
	 * Whether a word is in the text, also inside another or in letters set apart.
	 *
	 * @param string $folded Folded text.
	 * @param string $word   Folded word.
	 * @return bool
	 */
	private static function holds( string $folded, string $word ): bool {
		return false !== strpos( $folded, $word ) || ( strlen( $word ) >= 5 && false !== strpos( str_replace( ' ', '', $folded ), $word ) );
	}

	/**
	 * Choose the language whose common words are clearly the most frequent.
	 *
	 * @param string               $text  Text.
	 * @param array<string,string> $table Words by language.
	 * @return string Empty when none clearly leads.
	 */
	private static function by_words( string $text, array $table ): string {
		preg_match_all( '/\p{L}+/u', mb_strtolower( $text, 'UTF-8' ), $matches );
		$total = count( $matches[0] );
		if ( $total < self::MIN_WORDS ) {
			return '';
		}
		$counts = array_count_values( $matches[0] );
		$hits   = static function ( string $words ) use ( $counts ): int {
			return (int) array_sum( array_intersect_key( $counts, array_flip( explode( ' ', $words ) ) ) );
		};
		$scores = array_map( $hits, $table );
		arsort( $scores );
		$language = (string) array_key_first( $scores );
		$best     = $scores[ $language ];
		$sibling  = self::SIBLINGS[ $language ] ?? '';
		unset( $scores[ $language ], $scores[ $sibling ] );
		if ( $best < self::MIN_SHARE * $total || $best - reset( $scores ) < self::MIN_LEAD * $best ) {
			return '';
		}
		if ( '' !== $sibling ) {
			// The words both use say which pair it is; only the telling ones say which of the two.
			$own   = $hits( self::TELLING_WORDS[ $language ] );
			$other = $hits( self::TELLING_WORDS[ $sibling ] );
			if ( max( $own, $other ) < 3 || max( $own, $other ) < 3 * min( $own, $other ) ) {
				return '';
			}
			$language = $own > $other ? $language : $sibling;
		}
		return isset( $table[ $language ] ) ? $language : '';
	}
}
