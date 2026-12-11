<?php
/**
 * Anti-SSRF URL Guard, DNS Rebinding Protection, Redirect Validator, and Safe HTTP Client.
 *
 * @package AandsDev\Khattat\Security
 */

namespace AandsDev\Khattat\Security;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UrlGuard {

	const MAX_REDIRECTS      = 4;
	const DEFAULT_TIMEOUT    = 10;
	const MAX_TEXT_BYTES     = 2621440;  // 2.5 MB max for HTML / CSS.
	const MAX_FONT_BYTES     = 15728640; // 15 MB max for binary font file.

	/**
	 * Validate URL syntax, protocol, port, hostname, and DNS records against SSRF.
	 *
	 * @param string $url Raw URL to validate.
	 * @return array{url:string, host:string, port:int, scheme:string, ip:string}|WP_Error
	 */
	public static function validate_and_resolve( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || strlen( $url ) > 2048 ) {
			return new WP_Error( 'khattat_invalid_url', __( 'آدرس واردشده نامعتبر یا بیش از حد طولانی است.', 'khattat' ) );
		}

		// Reject control characters and backslashes.
		if ( preg_match( '/[\x00-\x1F\x7F\\\\]/', $url ) ) {
			return new WP_Error( 'khattat_invalid_url_chars', __( 'آدرس حاوی کاراکترهای غیرمجاز است.', 'khattat' ) );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'khattat_malformed_url', __( 'ساختار آدرس URL معتبر نیست.', 'khattat' ) );
		}

		$scheme = strtolower( $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'khattat_disallowed_scheme', __( 'فقط پروتکل‌های HTTP و HTTPS مجاز هستند.', 'khattat' ) );
		}

		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return new WP_Error( 'khattat_disallowed_credentials', __( 'استفاده از اطلاعات احراز هویت در آدرس مجاز نیست.', 'khattat' ) );
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, array( 80, 443 ), true ) ) {
			return new WP_Error( 'khattat_disallowed_port', __( 'فقط پورت‌های استاندارد وب (80 و 443) مجاز هستند.', 'khattat' ) );
		}

		$host = strtolower( trim( $parts['host'], '[]' ) );
		if ( self::is_forbidden_hostname( $host ) ) {
			return new WP_Error( 'khattat_blocked_host', __( 'دسترسی به هاست‌های محلی و داخلی مسدود است.', 'khattat' ) );
		}

		// Check if host itself is an IP literal.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( ! self::is_public_ip( $host ) ) {
				return new WP_Error( 'khattat_private_ip', __( 'دسترسی به آدرس‌های IP خصوصی یا رزروشده مجاز نیست.', 'khattat' ) );
			}
			return array(
				'url'    => esc_url_raw( $url ),
				'host'   => $host,
				'port'   => $port,
				'scheme' => $scheme,
				'ip'     => $host,
			);
		}

		// Resolve DNS records (IPv4 & IPv6) and ensure ALL resolved IPs are public.
		$resolved_ips = self::resolve_host_ips( $host );
		if ( empty( $resolved_ips ) ) {
			return new WP_Error( 'khattat_dns_failed', __( 'امکان شناسایی DNS دامنه موردنظر وجود ندارد.', 'khattat' ) );
		}

		foreach ( $resolved_ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new WP_Error( 'khattat_ssrf_blocked', __( 'دامنه موردنظر به یک IP داخلی یا غیرمجاز اشاره می‌کند (محافظت SSRF).', 'khattat' ) );
			}
		}

		return array(
			'url'    => esc_url_raw( $url ),
			'host'   => $host,
			'port'   => $port,
			'scheme' => $scheme,
			'ip'     => $resolved_ips[0],
		);
	}

	/**
	 * Perform a safe remote GET request with DNS IP pinning (anti-rebinding),
	 * hop-by-hop redirect verification, byte cap, and timeout enforcement.
	 *
	 * @param string $url       Target URL.
	 * @param array  $options   Optional overrides: max_bytes, timeout, user_agent, headers, method.
	 * @return array{body:string, status:int, headers:array, final_url:string, content_type:string}|WP_Error
	 */
	public static function safe_get( $url, array $options = array() ) {
		$max_bytes  = isset( $options['max_bytes'] ) ? (int) $options['max_bytes'] : self::MAX_TEXT_BYTES;
		$timeout    = isset( $options['timeout'] ) ? max( 3, min( 25, (int) $options['timeout'] ) ) : self::DEFAULT_TIMEOUT;
		$method     = isset( $options['method'] ) && 'HEAD' === strtoupper( $options['method'] ) ? 'HEAD' : 'GET';
		$user_agent = isset( $options['user_agent'] )
			? (string) $options['user_agent']
			: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

		$current_url = $url;

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$validated = self::validate_and_resolve( $current_url );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}

			$pinned_host = $validated['host'];
			$pinned_port = $validated['port'];
			$pinned_ip   = $validated['ip'];

			// Pin DNS resolution at the cURL transport layer to prevent time-of-check/time-of-use DNS rebinding.
			$curl_pinner = static function ( $handle ) use ( $pinned_host, $pinned_port, $pinned_ip ) {
				if ( function_exists( 'curl_setopt' ) && defined( 'CURLOPT_RESOLVE' ) && ! filter_var( $pinned_host, FILTER_VALIDATE_IP ) ) {
					$formatted_ip = strpos( $pinned_ip, ':' ) !== false ? '[' . $pinned_ip . ']' : $pinned_ip;
					@curl_setopt( $handle, CURLOPT_RESOLVE, array( "{$pinned_host}:{$pinned_port}:{$formatted_ip}" ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.curl_curl_setopt
				}
			};

			add_action( 'http_api_curl', $curl_pinner, 10, 1 );

			$request_args = array(
				'method'              => $method,
				'timeout'             => $timeout,
				'redirection'         => 0,
				'httpversion'         => '1.1',
				'user-agent'          => $user_agent,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => $max_bytes,
				'sslverify'           => true,
				'headers'             => isset( $options['headers'] ) && is_array( $options['headers'] ) ? $options['headers'] : array(),
			);

			$response = wp_remote_request( $validated['url'], $request_args );
			remove_action( 'http_api_curl', $curl_pinner, 10 );

			if ( is_wp_error( $response ) ) {
				return new WP_Error(
					'khattat_http_error',
					sprintf(
						/* translators: %s: error message */
						__( 'خطا در برقراری ارتباط با منبع خارجی: %s', 'khattat' ),
						$response->get_error_message()
					)
				);
			}

			$status  = (int) wp_remote_retrieve_response_code( $response );
			$headers = wp_remote_retrieve_headers( $response );
			$headers_arr = is_object( $headers ) && method_exists( $headers, 'getAll' ) ? $headers->getAll() : (array) $headers;

			// Handle HTTP redirects manually to validate each hop against SSRF.
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				if ( is_array( $location ) ) {
					$location = reset( $location );
				}
				if ( empty( $location ) ) {
					return new WP_Error( 'khattat_empty_redirect', __( 'تغییر مسیر (Redirect) بدون مقصد معتبر دریافت شد.', 'khattat' ) );
				}
				if ( self::MAX_REDIRECTS === $hop ) {
					return new WP_Error( 'khattat_too_many_redirects', __( 'تعداد تغییر مسیرهای آدرس بیش از حد مجاز است.', 'khattat' ) );
				}
				$current_url = self::resolve_relative_url( (string) $location, $validated['url'] );
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );
			if ( strlen( $body ) > $max_bytes ) {
				return new WP_Error( 'khattat_response_too_large', __( 'حجم پاسخ دریافتی از سقف مجاز امنیتی بیشتر است.', 'khattat' ) );
			}

			$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );

			return array(
				'body'         => $body,
				'status'       => $status,
				'headers'      => $headers_arr,
				'final_url'    => $validated['url'],
				'content_type' => $content_type,
			);
		}

		return new WP_Error( 'khattat_redirect_exceeded', __( 'خطا در پردازش تغییر مسیر آدرس.', 'khattat' ) );
	}

	/**
	 * Check whether hostname matches localhost or reserved internal TLDs.
	 *
	 * @param string $host Lowercase hostname.
	 * @return bool
	 */
	public static function is_forbidden_hostname( $host ) {
		$host = rtrim( $host, '.' );
		if ( '' === $host ) {
			return true;
		}

		$exact_blocked = array(
			'localhost',
			'localhost.localdomain',
			'ip6-localhost',
			'ip6-loopback',
			'metadata.google.internal',
			'metadata',
			'instance-data',
		);

		if ( in_array( $host, $exact_blocked, true ) ) {
			return true;
		}

		$blocked_suffixes = array( '.localhost', '.local', '.internal', '.intranet', '.corp', '.home', '.lan' );
		foreach ( $blocked_suffixes as $suffix ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}

		// Block octal/hex/integer obfuscated IPv4 hostnames (e.g. 2130706433 or 0x7f000001).
		if ( preg_match( '/^(0x[0-9a-f]+|\d+)$/i', $host ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Verify an IPv4 or IPv6 address is strictly globally routable public IP.
	 *
	 * @param string $ip IP string.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		// Unwrap IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1).
		if ( stripos( $ip, '::ffff:' ) === 0 ) {
			$mapped = substr( $ip, 7 );
			if ( filter_var( $mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$ip = $mapped;
			}
		}

		$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, $flags ) ) {
			return false;
		}

		// Additional explicit CIDR guard for Carrier-Grade NAT (100.64.0.0/10), link-local (169.254.0.0/16), and IPv6 link-local/unique-local.
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long = ip2long( $ip );
			if ( false === $long ) {
				return false;
			}
			$blocked_v4 = array(
				array( '0.0.0.0', '255.0.0.0' ),
				array( '10.0.0.0', '255.0.0.0' ),
				array( '100.64.0.0', '255.192.0.0' ),
				array( '127.0.0.0', '255.0.0.0' ),
				array( '169.254.0.0', '255.255.0.0' ),
				array( '172.16.0.0', '255.240.0.0' ),
				array( '192.0.0.0', '255.255.255.0' ),
				array( '192.168.0.0', '255.255.0.0' ),
				array( '198.18.0.0', '255.254.0.0' ),
			);
			foreach ( $blocked_v4 as $range ) {
				$net  = ip2long( $range[0] );
				$mask = ip2long( $range[1] );
				if ( ( $long & $mask ) === ( $net & $mask ) ) {
					return false;
				}
			}
			return true;
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $packed || strlen( $packed ) !== 16 ) {
				return false;
			}
			// Loopback ::1 or unspecified ::
			if ( str_repeat( "\x00", 15 ) . "\x01" === $packed || str_repeat( "\x00", 16 ) === $packed ) {
				return false;
			}
			$first_byte  = ord( $packed[0] );
			$second_byte = ord( $packed[1] );
			// Unique local fc00::/7
			if ( ( $first_byte & 0xFE ) === 0xFC ) {
				return false;
			}
			// Link-local fe80::/10
			if ( 0xFE === $first_byte && ( $second_byte & 0xC0 ) === 0x80 ) {
				return false;
			}
			return true;
		}

		return false;
	}

	/**
	 * Resolve hostname to all A and AAAA IP addresses.
	 *
	 * @param string $host Hostname.
	 * @return string[]
	 */
	public static function resolve_host_ips( $host ) {
		$ips = array();

		if ( function_exists( 'gethostbynamel' ) ) {
			$v4_list = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $v4_list ) ) {
				foreach ( $v4_list as $ip ) {
					if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
						$ips[] = $ip;
					}
				}
			}
		}

		if ( function_exists( 'dns_get_record' ) && defined( 'DNS_A' ) && defined( 'DNS_AAAA' ) ) {
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $records ) ) {
				foreach ( $records as $rec ) {
					if ( ! empty( $rec['ip'] ) && filter_var( $rec['ip'], FILTER_VALIDATE_IP ) ) {
						$ips[] = $rec['ip'];
					}
					if ( ! empty( $rec['ipv6'] ) && filter_var( $rec['ipv6'], FILTER_VALIDATE_IP ) ) {
						$ips[] = $rec['ipv6'];
					}
				}
			}
		}

		return array_values( array_unique( $ips ) );
	}

	/**
	 * Resolve a relative URL against a base URL cleanly (RFC 3986).
	 *
	 * @param string $relative Relative or absolute URL.
	 * @param string $base_url Base document or stylesheet URL.
	 * @return string
	 */
	public static function resolve_relative_url( $relative, $base_url ) {
		$relative = trim( $relative, " \t\n\r\0\x0B\"'" );
		if ( '' === $relative ) {
			return '';
		}

		// Reject data:, javascript:, file:, etc.
		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9+\-.]*:/', $relative ) ) {
			$scheme = strtolower( strtok( $relative, ':' ) );
			return in_array( $scheme, array( 'http', 'https' ), true ) ? $relative : '';
		}

		$base = wp_parse_url( $base_url );
		if ( ! is_array( $base ) || empty( $base['scheme'] ) || empty( $base['host'] ) ) {
			return '';
		}

		$scheme = strtolower( $base['scheme'] );
		$host   = $base['host'];
		$port   = isset( $base['port'] ) ? ':' . (int) $base['port'] : '';
		$origin = $scheme . '://' . $host . $port;

		// Protocol-relative //example.com/font.woff2
		if ( strpos( $relative, '//' ) === 0 ) {
			return $scheme . ':' . $relative;
		}

		// Root-relative /assets/font.woff2
		if ( strpos( $relative, '/' ) === 0 ) {
			return $origin . self::normalize_url_path( $relative );
		}

		// Query/fragment detach.
		$suffix = '';
		$q_pos  = strcspn( $relative, '?#' );
		if ( $q_pos < strlen( $relative ) ) {
			$suffix   = substr( $relative, $q_pos );
			$relative = substr( $relative, 0, $q_pos );
		}

		$base_path = isset( $base['path'] ) ? $base['path'] : '/';
		$dir_path  = preg_replace( '#/[^/]*$#', '/', $base_path );

		return $origin . self::normalize_url_path( $dir_path . $relative ) . $suffix;
	}

	/**
	 * Collapse ./ and ../ segments inside URL path safely.
	 *
	 * @param string $path Raw URL path.
	 * @return string
	 */
	private static function normalize_url_path( $path ) {
		$segments = explode( '/', $path );
		$resolved = array();

		foreach ( $segments as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				array_pop( $resolved );
			} else {
				$resolved[] = $seg;
			}
		}

		return '/' . implode( '/', $resolved );
	}

	/**
	 * Produce a traversal-proof safe storage filename with strict extension.
	 *
	 * @param string $base_name Base name (family + weight + style).
	 * @param string $extension Strict validated extension (woff2|woff|ttf).
	 * @return string
	 */
	public static function sanitize_storage_filename( $base_name, $extension ) {
		$extension = strtolower( preg_replace( '/[^a-z0-9]/i', '', $extension ) );
		if ( ! in_array( $extension, array( 'woff2', 'woff', 'ttf' ), true ) ) {
			$extension = 'woff2';
		}

		$clean_base = sanitize_title( $base_name );
		$clean_base = preg_replace( '/[^a-z0-9\-_]/', '', (string) $clean_base );
		if ( '' === $clean_base ) {
			$clean_base = 'khattat-font';
		}

		$clean_base = substr( $clean_base, 0, 80 );
		$hash       = substr( wp_hash( $base_name . microtime( true ) . wp_rand() ), 0, 8 );

		return $clean_base . '-' . $hash . '.' . $extension;
	}
}
