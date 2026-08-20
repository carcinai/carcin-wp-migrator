<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Carcin_Migrator_FS {

	public static function root() {
		return untrailingslashit( ABSPATH );
	}

	public static function resolve( $rel ) {
		$rel = ltrim( str_replace( [ '..', "\0" ], '', (string) $rel ), '/' );
		$abs = self::root() . '/' . $rel;
		$real = realpath( $abs );
		if ( ! $real ) { return null; }
		$root_real = realpath( self::root() );
		if ( strpos( $real, $root_real ) !== 0 ) { return null; }
		return $real;
	}

	public static function tree( $rel = 'wp-content', $depth = 8, $with_hash = false, $max_hash_bytes = 10485760 ) {
		$abs = self::resolve( $rel );
		if ( ! $abs ) { return null; }
		$out = [];
		$root_real = realpath( self::root() );
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $abs, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		$it->setMaxDepth( $depth );
		foreach ( $it as $f ) {
			if ( $f->isDir() ) { continue; }
			$path = $f->getPathname();
			$rel_path = ltrim( substr( $path, strlen( $root_real ) ), '/' );
			$size = $f->getSize();
			$row = [
				'path'  => $rel_path,
				'size'  => $size,
				'mtime' => $f->getMTime(),
			];
			if ( $with_hash && $size <= $max_hash_bytes ) {
				$row['sha256'] = hash_file( 'sha256', $path );
			}
			$out[] = $row;
		}
		return $out;
	}

	public static function stream( $rel ) {
		$abs = self::resolve( $rel );
		if ( ! $abs || ! is_file( $abs ) ) { return false; }
		$mime = self::guess_mime( $abs );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . filesize( $abs ) );
		header( 'X-Carcin-SHA256: ' . hash_file( 'sha256', $abs ) );
		$fh = fopen( $abs, 'rb' );
		if ( ! $fh ) { return false; }
		while ( ! feof( $fh ) ) {
			echo fread( $fh, 65536 );
			@ob_flush(); flush();
		}
		fclose( $fh );
		return true;
	}

	public static function push_to_r2( $paths_to_urls ) {
		$results = [];
		foreach ( $paths_to_urls as $rel => $url ) {
			$abs = self::resolve( $rel );
			if ( ! $abs || ! is_file( $abs ) ) {
				$results[ $rel ] = [ 'status' => 404, 'bytes' => 0 ];
				continue;
			}
			$size = filesize( $abs );
			$sha = hash_file( 'sha256', $abs );
			$fh = fopen( $abs, 'rb' );
			$ch = curl_init( $url );
			curl_setopt_array( $ch, [
				CURLOPT_PUT            => true,
				CURLOPT_INFILE         => $fh,
				CURLOPT_INFILESIZE     => $size,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HTTPHEADER     => [
					'Content-Type: ' . self::guess_mime( $abs ),
					'x-amz-content-sha256: ' . $sha,
				],
				CURLOPT_TIMEOUT        => 3600,
			] );
			curl_exec( $ch );
			$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			curl_close( $ch );
			fclose( $fh );
			$results[ $rel ] = [ 'status' => $code, 'bytes' => $size, 'sha256' => $sha ];
		}
		return $results;
	}

	public static function guess_mime( $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$map = [
			'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
			'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
			'pdf' => 'application/pdf', 'css' => 'text/css', 'js' => 'application/javascript',
			'json' => 'application/json', 'html' => 'text/html', 'htm' => 'text/html',
			'php' => 'application/x-php', 'txt' => 'text/plain', 'xml' => 'application/xml',
			'zip' => 'application/zip', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
			'mp3' => 'audio/mpeg', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
			'ttf' => 'font/ttf', 'otf' => 'font/otf', 'ico' => 'image/x-icon',
		];
		return $map[ $ext ] ?? 'application/octet-stream';
	}

	public static function dir_size( $rel ) {
		$abs = self::resolve( $rel );
		if ( ! $abs ) { return 0; }
		$total = 0;
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $abs, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $it as $f ) { if ( $f->isFile() ) { $total += $f->getSize(); } }
		return $total;
	}
}
