<?php
/**
 * Exports the plugin's curated builder-knowledge (Kadence / Spectra catalog
 * curation) into a versioned JSON pack the license server serves to licensed
 * sites. Run from a checkout that holds BOTH the plugin and this license
 * server (the monorepo), so it can read the catalog classes by reflection and
 * stay a faithful copy of the shipped consts.
 *
 *   php license-server/bin/export-builder-knowledge.php
 *
 * Writes license-server/data/builder-knowledge.json. Commit that file; it
 * auto-deploys to the live license server. The plugin reads these curated maps
 * from the server (with a slim bundled fallback), so the full curation need
 * not ship in the customer ZIP.
 *
 * No secrets, no WordPress: the catalog files are plain const arrays guarded by
 * `if ( ! defined( 'ABSPATH' ) ) exit;`, so defining ABSPATH lets us require
 * them and read their constants without booting WordPress.
 *
 * @package TstLicense
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	fwrite( STDERR, "Run from the command line.\n" );
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' ); // Satisfies the catalog files' guard.
}

$ls_root     = dirname( __DIR__ );                 // license-server/
$repo_root   = dirname( $ls_root );                // monorepo root
$plugin_root = $repo_root . '/rankorbit-mcp';

// Each catalog: file + class + the curated constants to export (only the
// hand-made maps, never live-registry data). Keep this list in step with the
// plugin's catalogs.
$catalogs = array(
	'kadence' => array(
		'file'      => $plugin_root . '/includes/blocks-catalog/class-kadence-blocks-catalog.php',
		'class'     => 'EMCP_Tools_Kadence_Blocks_Catalog',
		'constants' => array( 'TOP_LEVEL', 'CATEGORY', 'TITLES', 'HIGHLIGHT', 'STRUCTURE' ),
	),
	'spectra' => array(
		'file'      => $plugin_root . '/includes/blocks-catalog/class-spectra-catalog.php',
		'class'     => 'EMCP_Tools_Spectra_Catalog',
		'constants' => array( 'STRUCTURE', 'HIGHLIGHT', 'SHARED_ATTRS' ),
	),
);

$knowledge = array();

foreach ( $catalogs as $key => $spec ) {
	if ( ! is_file( $spec['file'] ) ) {
		fwrite( STDERR, "Missing catalog file: {$spec['file']}\n" );
		exit( 1 );
	}
	require_once $spec['file'];
	if ( ! class_exists( $spec['class'] ) ) {
		fwrite( STDERR, "Class not found after require: {$spec['class']}\n" );
		exit( 1 );
	}
	$rc  = new ReflectionClass( $spec['class'] );
	$map = array();
	foreach ( $spec['constants'] as $const ) {
		if ( ! $rc->hasConstant( $const ) ) {
			fwrite( STDERR, "Constant {$spec['class']}::{$const} not found.\n" );
			exit( 1 );
		}
		$map[ $const ] = $rc->getConstant( $const );
	}
	$knowledge[ $key ] = $map;
}

// Deterministic JSON of the knowledge for a stable content version.
$knowledge_json = json_encode(
	$knowledge,
	JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
);
if ( false === $knowledge_json ) {
	fwrite( STDERR, "Failed to encode knowledge JSON.\n" );
	exit( 1 );
}

$pack = array(
	'pack_version' => 'bk_' . substr( hash( 'sha256', $knowledge_json ), 0, 16 ),
	'generated_at' => gmdate( 'c' ),
	'knowledge'    => $knowledge,
);

$out_dir  = $ls_root . '/data';
$out_file = $out_dir . '/builder-knowledge.json';

// Shrink guard. Once the plugin's bundled consts are slimmed (the full curation
// now lives only in this JSON, which is the source of truth the server serves),
// re-running this exporter from the slim consts would clobber the full pack.
// Refuse to overwrite with FEWER total entries unless --force is passed.
$force = in_array( '--force', $argv, true );
$count_entries = static function ( array $k ): int {
	$n = 0;
	foreach ( $k as $maps ) {
		foreach ( (array) $maps as $v ) {
			$n += is_array( $v ) ? count( $v ) : 1;
		}
	}
	return $n;
};
if ( ! $force && is_file( $out_file ) ) {
	$existing = json_decode( (string) file_get_contents( $out_file ), true );
	$old_n    = is_array( $existing['knowledge'] ?? null ) ? $count_entries( $existing['knowledge'] ) : 0;
	$new_n    = $count_entries( $knowledge );
	if ( $new_n < $old_n ) {
		fwrite(
			STDERR,
			"Refusing to overwrite {$out_file}: new pack has {$new_n} entries vs {$old_n} already on disk.\n" .
			"The bundled plugin consts are intentionally slim; this JSON is the source of truth.\n" .
			"Edit builder-knowledge.json directly to grow the curation, or pass --force to override.\n"
		);
		exit( 1 );
	}
}
if ( ! is_dir( $out_dir ) && ! mkdir( $out_dir, 0755, true ) && ! is_dir( $out_dir ) ) {
	fwrite( STDERR, "Could not create {$out_dir}\n" );
	exit( 1 );
}

$written = file_put_contents(
	$out_file,
	json_encode( $pack, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n"
);
if ( false === $written ) {
	fwrite( STDERR, "Could not write {$out_file}\n" );
	exit( 1 );
}

printf(
	"Wrote %s\n  pack_version: %s\n  catalogs: %s\n  bytes: %d\n",
	$out_file,
	$pack['pack_version'],
	implode( ', ', array_keys( $knowledge ) ),
	$written
);
