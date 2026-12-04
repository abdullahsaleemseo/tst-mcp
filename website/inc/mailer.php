<?php
/**
 * Small mailer: SMTP (SSL on 465 or STARTTLS on 587, AUTH LOGIN) with a PHP
 * mail() fallback. Plain text + optional HTML, optional attachments.
 * No dependencies, so it runs on any Hostinger plan.
 */

declare(strict_types=1);

final class Tst_Mailer {

	/** @var string Last error, for the log. */
	public static $error = '';

	/**
	 * Sends one email.
	 *
	 * @param string   $to          Recipient address.
	 * @param string   $subject     Subject (one line).
	 * @param string   $text        Plain-text body.
	 * @param string   $html        HTML body ('' for text only).
	 * @param string   $reply_to    Reply-To address ('' for none).
	 * @param array[]  $attachments Each: ['path' => file, 'name' => filename, 'type' => mime].
	 */
	public static function send( string $to, string $subject, string $text, string $html = '', string $reply_to = '', array $attachments = array() ): bool {
		self::$error = '';
		$from      = (string) cfg( 'from_email' );
		$from_name = (string) cfg( 'from_name', 'TST MCP' );
		if ( ! self::address_ok( $to ) || ! self::address_ok( $from ) || ( '' !== $reply_to && ! self::address_ok( $reply_to ) ) ) {
			self::$error = 'invalid address';
			return false;
		}
		$subject = self::header_text( $subject );

		$boundary = 'b1_' . bin2hex( random_bytes( 12 ) );
		$alt      = 'b2_' . bin2hex( random_bytes( 12 ) );
		$headers  = array(
			'Date: ' . gmdate( 'D, d M Y H:i:s' ) . ' +0000',
			'From: ' . self::encode_name( $from_name ) . ' <' . $from . '>',
			'Message-ID: <' . bin2hex( random_bytes( 16 ) ) . '@' . ( substr( strrchr( $from, '@' ), 1 ) ?: 'localhost' ) . '>',
			'MIME-Version: 1.0',
		);
		if ( '' !== $reply_to ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		$body_alt = self::part_alternative( $alt, $text, $html );
		if ( $attachments ) {
			$headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
			$body      = "--{$boundary}\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n" . $body_alt . "\r\n";
			foreach ( $attachments as $file ) {
				if ( empty( $file['path'] ) || ! is_readable( $file['path'] ) ) {
					continue;
				}
				$name  = preg_replace( '/[^A-Za-z0-9._-]+/', '_', (string) ( $file['name'] ?? basename( $file['path'] ) ) );
				$type  = preg_match( '#^[a-z]+/[a-z0-9.+-]+$#i', (string) ( $file['type'] ?? '' ) ) ? $file['type'] : 'application/octet-stream';
				$body .= "--{$boundary}\r\nContent-Type: {$type}; name=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n"
					. "Content-Disposition: attachment; filename=\"{$name}\"\r\n\r\n"
					. chunk_split( base64_encode( (string) file_get_contents( $file['path'] ) ) ) . "\r\n";
			}
			$body .= "--{$boundary}--\r\n";
		} else {
			$headers[] = 'Content-Type: multipart/alternative; boundary="' . $alt . '"';
			$body      = $body_alt;
		}

		$smtp = (array) cfg( 'smtp', array() );
		if ( ! empty( $smtp['host'] ) ) {
			return self::smtp( $smtp, $from, $to, $subject, $headers, $body );
		}
		$ok = @mail( $to, '=?UTF-8?B?' . base64_encode( $subject ) . '?=', $body, implode( "\r\n", $headers ), '-f' . $from );
		if ( ! $ok ) {
			self::$error = 'mail() failed';
		}
		return $ok;
	}

	private static function part_alternative( string $alt, string $text, string $html ): string {
		$out = "--{$alt}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split( base64_encode( $text ) );
		if ( '' !== $html ) {
			$out .= "--{$alt}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split( base64_encode( $html ) );
		}
		return $out . "--{$alt}--\r\n";
	}

	private static function address_ok( string $address ): bool {
		return '' !== $address && ! preg_match( '/[\r\n,;<>]/', $address ) && false !== filter_var( $address, FILTER_VALIDATE_EMAIL );
	}

	private static function header_text( string $text ): string {
		return trim( preg_replace( '/[\r\n]+/', ' ', $text ) ?? '' );
	}

	private static function encode_name( string $name ): string {
		return '=?UTF-8?B?' . base64_encode( self::header_text( $name ) ) . '?=';
	}

	/** SMTP delivery with AUTH LOGIN. */
	private static function smtp( array $c, string $from, string $to, string $subject, array $headers, string $body ): bool {
		$enc     = strtolower( (string) ( $c['encryption'] ?? 'ssl' ) );
		$host    = (string) $c['host'];
		$port    = (int) ( $c['port'] ?? 465 );
		$timeout = (int) ( $c['timeout'] ?? 15 );
		$remote  = ( 'ssl' === $enc ? 'ssl://' : 'tcp://' ) . $host . ':' . $port;
		$ctx     = stream_context_create( array( 'ssl' => array( 'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host ) ) );
		$fp      = @stream_socket_client( $remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $fp ) {
			self::$error = "connect: {$errstr} ({$errno})";
			return false;
		}
		stream_set_timeout( $fp, $timeout );
		$ehlo = preg_replace( '/[^A-Za-z0-9.-]/', '', (string) ( $_SERVER['SERVER_NAME'] ?? 'localhost' ) ) ?: 'localhost';
		try {
			self::expect( $fp, 220 );
			self::cmd( $fp, 'EHLO ' . $ehlo, 250 );
			if ( 'tls' === $enc ) {
				self::cmd( $fp, 'STARTTLS', 220 );
				if ( ! stream_socket_enable_crypto( $fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT ) ) {
					throw new RuntimeException( 'STARTTLS failed' );
				}
				self::cmd( $fp, 'EHLO ' . $ehlo, 250 );
			}
			if ( '' !== (string) ( $c['username'] ?? '' ) ) {
				self::cmd( $fp, 'AUTH LOGIN', 334 );
				self::cmd( $fp, base64_encode( (string) $c['username'] ), 334 );
				self::cmd( $fp, base64_encode( (string) ( $c['password'] ?? '' ) ), 235 );
			}
			self::cmd( $fp, 'MAIL FROM:<' . $from . '>', 250 );
			self::cmd( $fp, 'RCPT TO:<' . $to . '>', array( 250, 251 ) );
			self::cmd( $fp, 'DATA', 354 );
			$data  = 'To: <' . $to . ">\r\n" . 'Subject: =?UTF-8?B?' . base64_encode( $subject ) . "?=\r\n" . implode( "\r\n", $headers ) . "\r\n\r\n" . $body;
			$data  = preg_replace( '/^\./m', '..', str_replace( array( "\r\n", "\r" ), "\n", $data ) );
			$data  = str_replace( "\n", "\r\n", (string) $data );
			fwrite( $fp, $data . "\r\n.\r\n" );
			self::expect( $fp, 250 );
			self::cmd( $fp, 'QUIT', 221 );
		} catch ( RuntimeException $e ) {
			self::$error = $e->getMessage();
			fclose( $fp );
			return false;
		}
		fclose( $fp );
		return true;
	}

	/**
	 * @param resource  $fp
	 * @param int|int[] $code
	 */
	private static function cmd( $fp, string $line, $code ): void {
		fwrite( $fp, $line . "\r\n" );
		self::expect( $fp, $code );
	}

	/**
	 * @param resource  $fp
	 * @param int|int[] $code
	 */
	private static function expect( $fp, $code ): void {
		$reply = '';
		while ( false !== ( $line = fgets( $fp, 1024 ) ) ) {
			$reply .= $line;
			if ( ' ' === ( $line[3] ?? ' ' ) ) {
				break;
			}
		}
		$got = (int) substr( $reply, 0, 3 );
		if ( ! in_array( $got, (array) $code, true ) ) {
			// Never log the password: AUTH replies carry no secrets, commands are not echoed.
			throw new RuntimeException( 'SMTP ' . ( '' === $reply ? 'no reply' : trim( $reply ) ) );
		}
	}
}

/** Shortcut used by the pages. Logs failures to storage/logs/mail.log. */
function send_mail( string $to, string $subject, string $text, string $html = '', string $reply_to = '', array $attachments = array() ): bool {
	$ok = Tst_Mailer::send( $to, $subject, $text, $html, $reply_to, $attachments );
	if ( ! $ok ) {
		site_log( 'mail', 'FAILED to=' . $to . ' subject="' . $subject . '" error=' . Tst_Mailer::$error );
	}
	return $ok;
}

/** A simple branded HTML email from title + rows + paragraphs. */
function email_html( string $title, array $rows, array $paragraphs = array() ): string {
	$tr = '';
	foreach ( $rows as $label => $value ) {
		$tr .= '<tr><td style="padding:8px 12px;color:#55597A;font-size:13px;white-space:nowrap;vertical-align:top">' . e( $label ) . '</td>'
			. '<td style="padding:8px 12px;color:#14141F;font-size:14px;font-weight:600">' . nl2br( e( $value ) ) . '</td></tr>';
	}
	$p = '';
	foreach ( $paragraphs as $para ) {
		$p .= '<p style="margin:0 0 12px;color:#14141F;font-size:14px;line-height:1.6">' . nl2br( e( $para ) ) . '</p>';
	}
	return '<!doctype html><html><body style="margin:0;background:#F7F7FB;font-family:Inter,Arial,sans-serif">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:14px;border:1px solid #EAEAF3;overflow:hidden">'
		. '<tr><td style="background:linear-gradient(135deg,#5B5FEF,#A855F7);background-color:#5B5FEF;padding:18px 22px;color:#fff;font-size:18px;font-weight:700">' . e( cfg( 'brand' ) ) . ' &middot; ' . e( $title ) . '</td></tr>'
		. '<tr><td style="padding:20px 10px 8px">' . ( $p ? '<div style="padding:0 12px 8px">' . $p . '</div>' : '' )
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $tr . '</table></td></tr>'
		. '<tr><td style="padding:14px 22px;color:#6B6F8C;font-size:12px;border-top:1px solid #EAEAF3">' . e( cfg( 'brand_full' ) ) . ' &middot; ' . e( cfg( 'site_url' ) ) . '</td></tr>'
		. '</table></td></tr></table></body></html>';
}
