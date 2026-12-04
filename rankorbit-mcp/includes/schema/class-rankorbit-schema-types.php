<?php
/**
 * Rank Orbit MCP: schema.org types the Schema module understands, and the
 * validation and normalising of schema items.
 *
 * Written for this fork. A schema item is { type, data } where data is the
 * JSON-LD object for that type (schema.org property names) without @context.
 * Known types get their required properties checked (the ones Google's rich
 * result documentation marks required); any other schema.org type is accepted
 * as "custom" with only structural checks.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Type registry and validator. Pure: no WordPress state is read here.
 */
final class RankOrbit_MCP_Schema_Types {

	/** Largest JSON size of one item, in bytes. */
	const MAX_ITEM_BYTES = 51200;

	/** Most nesting levels inside one item. */
	const MAX_DEPTH = 8;

	/** LocalBusiness subtypes offered for the site profile (all schema.org types). */
	const LOCAL_BUSINESS = array(
		'LocalBusiness', 'Dentist', 'Physician', 'MedicalClinic', 'Hospital', 'Pharmacy', 'Optician',
		'LegalService', 'Attorney', 'Notary', 'AccountingService', 'FinancialService', 'InsuranceAgency',
		'RealEstateAgent', 'Restaurant', 'CafeOrCoffeeShop', 'Bakery', 'FastFoodRestaurant', 'BarOrPub',
		'Store', 'ClothingStore', 'ElectronicsStore', 'FurnitureStore', 'GroceryStore', 'HardwareStore',
		'JewelryStore', 'AutoRepair', 'AutoDealer', 'BeautySalon', 'HairSalon', 'DaySpa', 'HealthClub',
		'HomeAndConstructionBusiness', 'Electrician', 'Plumber', 'HVACBusiness', 'RoofingContractor',
		'GeneralContractor', 'HousePainter', 'Locksmith', 'MovingCompany', 'MedicalBusiness', 'Florist', 'PetStore',
		'ProfessionalService', 'TravelAgency', 'LodgingBusiness', 'Hotel', 'ChildCare', 'Preschool',
		'EducationalOrganization', 'School', 'VeterinaryCare', 'EmploymentAgency', 'SportsActivityLocation',
	);

	/** Page types: they change the type of the page itself (WebPage subtypes). */
	const PAGE_TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'FAQPage', 'CollectionPage', 'ItemPage', 'MedicalWebPage', 'QAPage', 'ProfilePage', 'SearchResultsPage', 'CheckoutPage', 'RealEstateListing' );

	/**
	 * Known item types: group, required properties, recommended properties.
	 * Required entries may be "a|b" meaning at least one of them.
	 *
	 * @return array<string,array{group:string,required:string[],recommended:string[],note?:string}>
	 */
	public static function known(): array {
		$business = array(
			'group'       => 'business',
			'required'    => array( 'name', 'address' ),
			'recommended' => array( 'telephone', 'url', 'image', 'logo', 'priceRange', 'openingHoursSpecification', 'geo', 'sameAs', 'areaServed', 'email', 'description' ),
		);
		$types = array(
			'Organization'    => array(
				'group'       => 'business',
				'required'    => array( 'name' ),
				'recommended' => array( 'url', 'logo', 'sameAs', 'telephone', 'email', 'address', 'description', 'contactPoint' ),
			),
			'Person'          => array(
				'group'       => 'business',
				'required'    => array( 'name' ),
				'recommended' => array( 'url', 'image', 'jobTitle', 'sameAs', 'worksFor' ),
			),
			'Service'         => array(
				'group'       => 'content',
				'required'    => array( 'name|serviceType' ),
				'recommended' => array( 'description', 'serviceType', 'areaServed', 'provider', 'offers', 'image', 'url' ),
				'note'        => 'provider defaults to the site business profile.',
			),
			'FAQPage'         => array(
				'group'       => 'content',
				'required'    => array( 'mainEntity' ),
				'recommended' => array(),
				'note'        => 'Pass faqs: [{question, answer}] instead of mainEntity if easier. Google shows FAQ rich results only for well-known government and health sites; the markup still describes the page for search engines and AI assistants.',
			),
			'Product'         => array(
				'group'       => 'content',
				'required'    => array( 'name', 'offers|review|aggregateRating' ),
				'recommended' => array( 'image', 'description', 'sku', 'brand', 'gtin', 'mpn' ),
			),
			'Review'          => array(
				'group'       => 'content',
				'required'    => array( 'itemReviewed', 'reviewRating', 'author' ),
				'recommended' => array( 'datePublished', 'reviewBody' ),
			),
			'Event'           => array(
				'group'       => 'content',
				'required'    => array( 'name', 'startDate', 'location' ),
				'recommended' => array( 'endDate', 'description', 'image', 'offers', 'organizer', 'eventStatus', 'eventAttendanceMode', 'performer' ),
				'note'        => 'organizer defaults to the site business profile.',
			),
			'HowTo'           => array(
				'group'       => 'content',
				'required'    => array( 'name', 'step' ),
				'recommended' => array( 'description', 'image', 'totalTime', 'supply', 'tool' ),
			),
			'Article'         => array(
				'group'       => 'content',
				'required'    => array(),
				'recommended' => array( 'headline', 'image', 'datePublished', 'dateModified', 'author' ),
				'note'        => 'headline, dates, author, url and publisher are filled from the post when missing.',
			),
			'VideoObject'     => array(
				'group'       => 'content',
				'required'    => array( 'name', 'thumbnailUrl', 'uploadDate' ),
				'recommended' => array( 'description', 'contentUrl', 'embedUrl', 'duration' ),
			),
			'Course'          => array(
				'group'       => 'content',
				'required'    => array( 'name', 'description' ),
				'recommended' => array( 'provider', 'offers', 'hasCourseInstance' ),
				'note'        => 'provider defaults to the site business profile.',
			),
			'JobPosting'      => array(
				'group'       => 'content',
				'required'    => array( 'title', 'description', 'datePosted', 'hiringOrganization', 'jobLocation|applicantLocationRequirements' ),
				'recommended' => array( 'employmentType', 'validThrough', 'baseSalary' ),
				'note'        => 'hiringOrganization defaults to the site business profile.',
			),
			'Recipe'          => array(
				'group'       => 'content',
				'required'    => array( 'name', 'image' ),
				'recommended' => array( 'recipeIngredient', 'recipeInstructions', 'author', 'prepTime', 'cookTime', 'nutrition' ),
			),
			'BreadcrumbList'  => array(
				'group'       => 'content',
				'required'    => array( 'itemListElement' ),
				'recommended' => array(),
			),
			'SoftwareApplication' => array(
				'group'       => 'content',
				'required'    => array( 'name', 'offers|aggregateRating|review' ),
				'recommended' => array( 'operatingSystem', 'applicationCategory' ),
			),
		);
		foreach ( array( 'BlogPosting', 'NewsArticle' ) as $article ) {
			$types[ $article ] = $types['Article'];
		}
		foreach ( self::LOCAL_BUSINESS as $sub ) {
			$types[ $sub ] = $business;
		}
		foreach ( self::PAGE_TYPES as $page ) {
			if ( 'FAQPage' === $page ) {
				continue;
			}
			$types[ $page ] = array(
				'group'       => 'page',
				'required'    => array(),
				'recommended' => array( 'name', 'description' ),
				'note'        => 'Sets the type of the page itself; merged into the SEO plugin\'s WebPage node when there is one.',
			);
		}
		return $types;
	}

	/** Whether a type is a business type allowed for the site profile. */
	public static function is_business( string $type ): bool {
		$known = self::known();
		return isset( $known[ $type ] ) && 'business' === $known[ $type ]['group'];
	}

	/** Whether a type is a page type (changes the page's own @type). */
	public static function is_page_type( string $type ): bool {
		return in_array( $type, self::PAGE_TYPES, true ) && 'FAQPage' !== $type;
	}

	/**
	 * Validate and normalise an item. Returns the clean data (with @type, without
	 * @context) or an error message list.
	 *
	 * @param string $type Schema type.
	 * @param mixed  $data JSON-LD data.
	 * @param array  $faqs Optional FAQ pairs for FAQPage.
	 * @return array{data:array,warnings:string[]}|array{errors:string[]}
	 */
	public static function validate( string $type, $data, array $faqs = array() ): array {
		$errors = array();
		if ( ! preg_match( '/^[A-Z][A-Za-z0-9]{1,60}$/', $type ) ) {
			return array( 'errors' => array( 'type must be a schema.org type name such as LocalBusiness, Service or FAQPage.' ) );
		}
		if ( null === $data ) {
			$data = array();
		}
		if ( ! is_array( $data ) || ( $data && array_is_list( $data ) ) ) {
			return array( 'errors' => array( 'data must be a JSON object of schema.org properties.' ) );
		}
		if ( 'FAQPage' === $type && $faqs ) {
			$built = self::faq_entities( $faqs );
			if ( isset( $built['errors'] ) ) {
				return $built;
			}
			$data['mainEntity'] = $built['entities'];
		}

		$data = self::clean( $data, 0, $errors );
		if ( $errors ) {
			return array( 'errors' => $errors );
		}
		unset( $data['@context'], $data['@id'] );
		unset( $data['@type'] );
		$data = array( '@type' => $type ) + $data;

		$known    = self::known();
		$warnings = array();
		if ( isset( $known[ $type ] ) ) {
			foreach ( $known[ $type ]['required'] as $req ) {
				$any = false;
				foreach ( explode( '|', $req ) as $prop ) {
					if ( self::filled( $data[ $prop ] ?? null ) ) {
						$any = true;
						break;
					}
				}
				if ( ! $any && ! self::auto_filled( $type, $req ) ) {
					$errors[] = sprintf( '%s needs %s.', $type, str_replace( '|', ' or ', $req ) );
				}
			}
			foreach ( $known[ $type ]['recommended'] as $rec ) {
				if ( ! self::filled( $data[ $rec ] ?? null ) && ! self::auto_filled( $type, $rec ) ) {
					$warnings[] = $rec;
				}
			}
			if ( 'FAQPage' === $type && isset( $data['mainEntity'] ) ) {
				$errors = array_merge( $errors, self::check_faq( $data['mainEntity'] ) );
			}
			if ( self::is_business( $type ) && isset( $data['address'] ) && ! is_array( $data['address'] ) && ! is_string( $data['address'] ) ) {
				$errors[] = 'address must be a PostalAddress object or text.';
			}
		} else {
			$warnings[] = 'custom type: only structure was checked';
		}

		if ( $errors ) {
			return array( 'errors' => $errors );
		}
		$json = wp_json_encode( $data );
		if ( false === $json || strlen( $json ) > self::MAX_ITEM_BYTES ) {
			return array( 'errors' => array( 'The schema item is too large (limit 50 KB).' ) );
		}
		return array(
			'data'     => $data,
			'warnings' => $warnings ? array( 'missing recommended: ' . implode( ', ', $warnings ) ) : array(),
		);
	}

	/**
	 * Properties the output fills in on its own, so they are not demanded.
	 *
	 * @param string $type Type.
	 * @param string $prop Property (or a|b group).
	 * @return bool
	 */
	private static function auto_filled( string $type, string $prop ): bool {
		$auto = array(
			'Service'     => array( 'provider', 'url' ),
			'Event'       => array( 'organizer' ),
			'Course'      => array( 'provider' ),
			'JobPosting'  => array( 'hiringOrganization' ),
			'Article'     => array( 'headline', 'datePublished', 'dateModified', 'author', 'image' ),
			'BlogPosting' => array( 'headline', 'datePublished', 'dateModified', 'author', 'image' ),
			'NewsArticle' => array( 'headline', 'datePublished', 'dateModified', 'author', 'image' ),
		);
		if ( self::is_page_type( $type ) ) {
			return in_array( $prop, array( 'name', 'description' ), true );
		}
		return in_array( $prop, $auto[ $type ] ?? array(), true );
	}

	/**
	 * Build FAQ Question entities from simple pairs.
	 *
	 * @param array $faqs [{question, answer}].
	 * @return array{entities:array}|array{errors:string[]}
	 */
	public static function faq_entities( array $faqs ): array {
		$out = array();
		foreach ( array_values( $faqs ) as $i => $pair ) {
			$q = is_array( $pair ) ? trim( (string) ( $pair['question'] ?? '' ) ) : '';
			$a = is_array( $pair ) ? trim( (string) ( $pair['answer'] ?? '' ) ) : '';
			if ( '' === $q || '' === $a ) {
				return array( 'errors' => array( sprintf( 'faqs[%d] needs a question and an answer.', $i ) ) );
			}
			$out[] = array(
				'@type'          => 'Question',
				'name'           => $q,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $a,
				),
			);
		}
		if ( ! $out ) {
			return array( 'errors' => array( 'faqs must hold at least one {question, answer}.' ) );
		}
		return array( 'entities' => $out );
	}

	/**
	 * Check FAQ mainEntity structure.
	 *
	 * @param mixed $entities mainEntity.
	 * @return string[] Errors.
	 */
	private static function check_faq( $entities ): array {
		if ( ! is_array( $entities ) || ! array_is_list( $entities ) || ! $entities ) {
			return array( 'FAQPage mainEntity must be a list of Question objects.' );
		}
		foreach ( $entities as $i => $q ) {
			if ( ! is_array( $q ) || ! self::filled( $q['name'] ?? null ) || ! self::filled( $q['acceptedAnswer']['text'] ?? null ) ) {
				return array( sprintf( 'FAQPage mainEntity[%d] needs name and acceptedAnswer.text.', $i ) );
			}
		}
		return array();
	}

	/**
	 * Recursively clean a value: strings trimmed and stripped of tags (FAQ
	 * answers keep basic HTML Google allows), keys checked, depth limited.
	 *
	 * @param mixed    $value  Value.
	 * @param int      $depth  Depth.
	 * @param string[] $errors Errors (by reference).
	 * @param string   $key    Parent key.
	 * @return mixed
	 */
	private static function clean( $value, int $depth, array &$errors, string $key = '' ) {
		if ( $depth > self::MAX_DEPTH ) {
			$errors[] = 'The schema item is nested too deeply.';
			return null;
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( is_string( $k ) && ! preg_match( '/^@?[A-Za-z][A-Za-z0-9_]{0,60}$/', $k ) ) {
					$errors[] = sprintf( 'Invalid property name: %s.', $k );
					continue;
				}
				$clean = self::clean( $v, $depth + 1, $errors, is_string( $k ) ? $k : $key );
				if ( null === $clean || '' === $clean || array() === $clean ) {
					continue;
				}
				$out[ $k ] = $clean;
			}
			return array_is_list( $value ) ? array_values( $out ) : $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( null === $value ) {
			return null;
		}
		if ( ! is_string( $value ) ) {
			$errors[] = 'Schema values must be text, numbers, booleans, objects or lists.';
			return null;
		}
		$value = trim( $value );
		if ( 'text' === $key || 'reviewBody' === $key ) {
			// Google allows a few HTML tags in answers and review bodies.
			return wp_kses( $value, array( 'a' => array( 'href' => true ), 'br' => array(), 'p' => array(), 'b' => array(), 'strong' => array(), 'i' => array(), 'em' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'h2' => array(), 'h3' => array(), 'h4' => array() ) );
		}
		return wp_strip_all_tags( $value );
	}

	/** Whether a property value counts as present. */
	private static function filled( $value ): bool {
		if ( is_array( $value ) ) {
			return array() !== $value;
		}
		return null !== $value && '' !== trim( (string) $value );
	}
}
