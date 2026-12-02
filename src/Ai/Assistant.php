<?php
/**
 * AI suggestions: titles and meta descriptions for a post, and alt text for
 * an image. On WordPress 7.0+ they can use the site's own AI settings (the
 * AI Client, wp_ai_client_prompt(), with the provider connected under
 * Settings → Connectors). Otherwise they use the site's own API key (BYOK)
 * and go straight from the site to the provider over wp_remote_post (a
 * WordPress plugin cannot bundle each provider's SDK). Nothing passes
 * through 8blocks.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Ai;

use AetherSEO\Core\Crypto;
use AetherSEO\Core\Options;
use AetherSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

class Assistant {

	/** Longest content sent for a title/description suggestion (about 15k tokens). */
	const MAX_CONTENT = 60000;

	/** @return array provider => [ label, default model, key URL ] */
	public static function providers() {
		$providers = array();
		if ( self::site_ai() ) {
			// No key and no default model: WordPress picks a model from the connected provider.
			$providers['wordpress'] = array( __( 'WordPress (site AI settings)', 'aether-seo' ), '', admin_url( 'options-connectors.php' ) );
		}
		$providers += array(
			'anthropic' => array( 'Anthropic (Claude)', 'claude-opus-5-5', 'https://console.anthropic.com/settings/keys' ),
			'openai'    => array( 'OpenAI', 'gpt-5-mini', 'https://platform.openai.com/api-keys' ),
			'xai'       => array( 'xAI (Grok)', 'grok-4', 'https://console.x.ai/' ),
		);
		return (array) apply_filters( 'aether_seo_ai_providers', $providers );
	}

	/** @return bool The chosen provider can answer: the site's AI settings, or a provider and key. */
	public static function ready() {
		$provider = self::provider();
		if ( 'wordpress' === $provider ) {
			return isset( self::providers()['wordpress'] ) && self::site_ai_ready();
		}
		return '' !== self::key() && isset( self::providers()[ $provider ] );
	}

	/**
	 * The chosen provider. Without a key, the site's own AI settings are used
	 * when they can answer: a BYOK provider without a key never can.
	 *
	 * @return string
	 */
	public static function provider() {
		$provider = (string) Options::get( 'ai.provider', 'anthropic' );
		if ( 'wordpress' !== $provider && '' === self::key() && self::site_ai_ready() ) {
			return 'wordpress';
		}
		return $provider;
	}

	/** @return bool WordPress has the AI Client (7.0+) and AI is not turned off on this site. */
	public static function site_ai() {
		return function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() );
	}

	/**
	 * A provider is connected in WordPress with a model that writes text. Core
	 * caches the provider's model list, so repeat checks are cheap.
	 *
	 * @return bool
	 */
	public static function site_ai_ready() {
		return self::site_ai() && true === wp_ai_client_prompt()->is_supported_for_text_generation();
	}

	/** @return string Decrypted key. */
	public static function key() {
		return Crypto::decrypt( (string) Options::get( 'ai.key', '' ) );
	}

	/** @return string Model to use. */
	public static function model() {
		$model = trim( (string) Options::get( 'ai.model', '' ) );
		if ( '' !== $model ) {
			return $model;
		}
		$providers = self::providers();
		return isset( $providers[ self::provider() ] ) ? $providers[ self::provider() ][1] : '';
	}

	/**
	 * Three titles and three meta descriptions for a post.
	 *
	 * @param \WP_Post $post  Post (may carry unsaved editor content).
	 * @param string   $focus Focus keyphrase.
	 * @return array|\WP_Error titles, descriptions.
	 */
	public static function meta( $post, $focus ) {
		$content = Text::content( $post );
		if ( Text::len( $content ) < 50 ) {
			return new \WP_Error( 'aether_ai_empty', __( 'Write some content first: the suggestions are based on it.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		if ( Text::len( $content ) > self::MAX_CONTENT ) {
			$content = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, self::MAX_CONTENT ) : substr( $content, 0, self::MAX_CONTENT );
		}
		$voice  = trim( (string) apply_filters( 'aether_seo_ai_voice', '' ) );
		$system = 'You write search snippets for web pages. Write exactly 3 SEO titles (30-60 characters each) and exactly 3 meta descriptions (120-155 characters each) for the page the user sends. '
			. 'Each title must be specific to this page and make a searcher want to click; put the focus keyphrase near the start when one is given. Each description must summarise what the reader gets and end with a reason to click. '
			. 'Write in the language of the page. Do not use the site name, quotation marks, emoji or clickbait. Vary the three options so the writer has a real choice.'
			. ( '' !== $voice ? ' Brand voice: ' . $voice : '' );
		$user   = 'Site: ' . get_bloginfo( 'name' ) . "\n"
			. 'Current title: ' . get_the_title( $post ) . "\n"
			. ( '' !== trim( $focus ) ? 'Focus keyphrase: ' . trim( $focus ) . "\n" : '' )
			. "Page content:\n" . $content;
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'titles'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'descriptions' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'             => array( 'titles', 'descriptions' ),
			'additionalProperties' => false,
		);
		$data   = self::ask( $system, array( array( 'type' => 'text', 'text' => $user ) ), $schema, 'seo_snippets' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$clean = function ( $list ) {
			$out = array();
			foreach ( (array) $list as $item ) {
				$item = trim( sanitize_text_field( (string) $item ), " \"'" );
				if ( '' !== $item ) {
					$out[] = $item;
				}
			}
			return array_slice( array_values( array_unique( $out ) ), 0, 3 );
		};
		return array(
			'titles'       => $clean( isset( $data['titles'] ) ? $data['titles'] : array() ),
			'descriptions' => $clean( isset( $data['descriptions'] ) ? $data['descriptions'] : array() ),
		);
	}

	/**
	 * Alt text for an image in the media library.
	 *
	 * @param int $attachment_id Image.
	 * @return string|\WP_Error
	 */
	public static function alt( $attachment_id ) {
		$image = self::image_data( $attachment_id );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		$parent  = (int) wp_get_post_parent_id( $attachment_id );
		$context = $parent ? 'The image appears on a page titled: ' . get_the_title( $parent ) . '.' : '';
		$system  = 'You write alt text for images on websites. Describe what the image shows and why it matters on the page, in one plain sentence of at most 125 characters. '
			. 'Do not start with "Image of" or "Picture of". Name visible text, people\'s roles (not identities) and key objects. Write in ' . get_bloginfo( 'language' ) . '.';
		$schema  = array(
			'type'                 => 'object',
			'properties'           => array( 'alt' => array( 'type' => 'string' ) ),
			'required'             => array( 'alt' ),
			'additionalProperties' => false,
		);
		$data    = self::ask(
			$system,
			array(
				array(
					'type'       => 'image',
					'media_type' => $image['type'],
					'data'       => $image['data'],
				),
				array(
					'type' => 'text',
					'text' => trim( $context . ' Write the alt text for this image.' ),
				),
			),
			$schema,
			'alt_text'
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$alt = trim( sanitize_text_field( isset( $data['alt'] ) ? (string) $data['alt'] : '' ), " \"'" );
		return '' === $alt ? new \WP_Error( 'aether_ai_empty', __( 'The AI returned no alt text.', 'aether-seo' ), array( 'status' => 502 ) ) : $alt;
	}

	/**
	 * A local copy of the image, base64: local and staging sites are often not
	 * reachable from the provider, so URLs are never sent.
	 *
	 * @param int $id Attachment.
	 * @return array|\WP_Error type, data.
	 */
	private static function image_data( $id ) {
		if ( ! wp_attachment_is_image( $id ) ) {
			return new \WP_Error( 'aether_ai_not_image', __( 'That file is not an image.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		$file = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		// Prefer the "large" size: plenty of detail, a fraction of the upload.
		if ( $file && ! empty( $meta['sizes']['large']['file'] ) ) {
			$large = path_join( dirname( $file ), $meta['sizes']['large']['file'] );
			if ( is_readable( $large ) ) {
				$file = $large;
			}
		}
		if ( ! $file || ! is_readable( $file ) ) {
			return new \WP_Error( 'aether_ai_no_file', __( 'The image file could not be read.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		$type = wp_check_filetype( $file );
		$type = (string) $type['type'];
		if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return new \WP_Error( 'aether_ai_type', __( 'Alt text can be written for JPEG, PNG, GIF and WebP images.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		if ( filesize( $file ) > 4 * MB_IN_BYTES ) {
			return new \WP_Error( 'aether_ai_size', __( 'The image is larger than 4 MB.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		return array(
			'type' => $type,
			'data' => base64_encode( (string) file_get_contents( $file ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local image to API payload.
		);
	}

	/**
	 * One structured request to the chosen provider.
	 *
	 * @param string $system System prompt.
	 * @param array  $parts  Content parts: { type: text, text } or { type: image, media_type, data }.
	 * @param array  $schema JSON schema of the answer.
	 * @param string $name   Schema name (OpenAI-style APIs).
	 * @return array|\WP_Error Decoded answer.
	 */
	public static function ask( $system, array $parts, array $schema, $name ) {
		if ( ! self::ready() ) {
			$msg = self::site_ai()
				? __( 'Connect an AI provider in Settings → Connectors, or add an API key in Aether SEO → Settings → AI.', 'aether-seo' )
				: __( 'Add an API key in Aether SEO → Settings → AI first.', 'aether-seo' );
			return new \WP_Error( 'aether_ai_off', $msg, array( 'status' => 400 ) );
		}
		$provider = self::provider();
		$text     = 'wordpress' === $provider ? self::site_text( $system, $parts, $schema ) : self::http_text( $provider, $system, $parts, $schema, $name );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'aether_ai_parse', __( 'The AI answer was not in the expected format. Try again.', 'aether-seo' ), array( 'status' => 502 ) );
		}
		return $data;
	}

	/**
	 * Through the WordPress AI Client: the provider, key and model are the
	 * site's own settings, and WordPress makes the HTTP request.
	 *
	 * @param string $system System prompt.
	 * @param array  $parts  Content parts.
	 * @param array  $schema Schema.
	 * @return string|\WP_Error JSON text.
	 */
	private static function site_text( $system, array $parts, array $schema ) {
		$prompt = wp_ai_client_prompt()->using_system_instruction( $system )->as_json_response( $schema );
		foreach ( $parts as $part ) {
			$prompt = 'image' === $part['type'] ? $prompt->with_file( 'data:' . $part['media_type'] . ';base64,' . $part['data'] ) : $prompt->with_text( $part['text'] );
		}
		$model = trim( (string) Options::get( 'ai.model', '' ) );
		if ( '' !== $model ) {
			// A preference only: WordPress falls back to another model when the connected provider lacks this one.
			$prompt = $prompt->using_model_preference( $model );
		}
		/**
		 * Filter the WordPress AI Client prompt before it is sent.
		 *
		 * @param \WP_AI_Client_Prompt_Builder $prompt Prompt builder.
		 */
		$prompt = apply_filters( 'aether_seo_ai_prompt', $prompt );
		$result = $prompt->generate_text_result();
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
			if ( 401 === $status || 403 === $status ) {
				$msg = __( 'The AI provider rejected the site\'s credentials. Check them in Settings → Connectors.', 'aether-seo' );
			} elseif ( 429 === $status ) {
				$msg = __( 'The AI provider is rate limiting this site, or its credit has run out. Try again shortly.', 'aether-seo' );
			} else {
				/* translators: %s: error message. */
				$msg = sprintf( __( 'The AI provider connected in WordPress could not answer: %s', 'aether-seo' ), sanitize_text_field( $result->get_error_message() ) );
			}
			return new \WP_Error( 'aether_ai_site', $msg, array( 'status' => 502 ) );
		}
		$candidates = $result->getCandidates();
		$finish     = (string) $candidates[0]->getFinishReason()->value;
		if ( 'content_filter' === $finish ) {
			return new \WP_Error( 'aether_ai_refused', __( 'The AI declined this request.', 'aether-seo' ), array( 'status' => 422 ) );
		}
		if ( 'length' === $finish ) {
			return new \WP_Error( 'aether_ai_cut', __( 'The AI answer was cut off. Try again.', 'aether-seo' ), array( 'status' => 502 ) );
		}
		try {
			return $result->toText();
		} catch ( \Exception $e ) {
			return new \WP_Error( 'aether_ai_parse', __( 'Empty answer from the AI provider.', 'aether-seo' ), array( 'status' => 502 ) );
		}
	}

	/**
	 * Straight to the provider's API with the site's key.
	 *
	 * @param string $provider anthropic|openai|xai.
	 * @param string $system   System prompt.
	 * @param array  $parts    Content parts.
	 * @param array  $schema   Schema.
	 * @param string $name     Schema name.
	 * @return string|\WP_Error JSON text.
	 */
	private static function http_text( $provider, $system, array $parts, array $schema, $name ) {
		$request = 'anthropic' === $provider ? self::anthropic_request( $system, $parts, $schema ) : self::openai_request( $provider, $system, $parts, $schema, $name );
		/**
		 * Filter the HTTP request before it is sent: url, args.
		 *
		 * @param array  $request  url, args.
		 * @param string $provider Provider.
		 */
		$request  = (array) apply_filters( 'aether_seo_ai_request', $request, $provider );
		$response = wp_remote_post( $request['url'], $request['args'] );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'aether_ai_http', sprintf( __( 'Could not reach the AI provider: %s', 'aether-seo' ), $response->get_error_message() ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			return self::api_error( $code, is_array( $body ) ? $body : array() );
		}
		return 'anthropic' === $provider ? self::anthropic_text( $body ) : self::openai_text( $body );
	}

	/**
	 * Anthropic Messages API with structured output. Claude Opus 5.5 always
	 * thinks; low effort keeps these short tasks fast. Server-side fallbacks
	 * re-run a request a safety classifier declines on a fitting model.
	 *
	 * @param string $system System prompt.
	 * @param array  $parts  Content parts.
	 * @param array  $schema Schema.
	 * @return array url, args.
	 */
	private static function anthropic_request( $system, $parts, $schema ) {
		$content = array();
		foreach ( $parts as $part ) {
			if ( 'image' === $part['type'] ) {
				$content[] = array(
					'type'   => 'image',
					'source' => array(
						'type'       => 'base64',
						'media_type' => $part['media_type'],
						'data'       => $part['data'],
					),
				);
			} else {
				$content[] = array(
					'type' => 'text',
					'text' => $part['text'],
				);
			}
		}
		$body = array(
			'model'         => self::model(),
			'max_tokens'    => 16000,
			'system'        => $system,
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
			'output_config' => array(
				'effort' => 'low',
				'format' => array(
					'type'   => 'json_schema',
					'schema' => $schema,
				),
			),
			'fallbacks'     => 'default',
		);
		return array(
			'url'  => 'https://api.anthropic.com/v1/messages', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- only with the site owner's own API key; the service is listed in the readme.
			'args' => array(
				'timeout' => 90,
				'headers' => array(
					'content-type'      => 'application/json',
					'x-api-key'         => self::key(),
					'anthropic-version' => '2023-06-01',
					'anthropic-beta'    => 'server-side-fallback-2026-07-01',
				),
				'body'    => wp_json_encode( $body ),
			),
		);
	}

	/**
	 * @param array|null $body Response.
	 * @return string|\WP_Error JSON text.
	 */
	private static function anthropic_text( $body ) {
		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'aether_ai_parse', __( 'Empty answer from the AI provider.', 'aether-seo' ), array( 'status' => 502 ) );
		}
		if ( isset( $body['stop_reason'] ) && 'refusal' === $body['stop_reason'] ) {
			return new \WP_Error( 'aether_ai_refused', __( 'The AI declined this request.', 'aether-seo' ), array( 'status' => 422 ) );
		}
		if ( isset( $body['stop_reason'] ) && 'max_tokens' === $body['stop_reason'] ) {
			return new \WP_Error( 'aether_ai_cut', __( 'The AI answer was cut off. Try again.', 'aether-seo' ), array( 'status' => 502 ) );
		}
		foreach ( isset( $body['content'] ) ? (array) $body['content'] : array() as $block ) {
			if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
				return (string) $block['text'];
			}
		}
		return new \WP_Error( 'aether_ai_parse', __( 'Empty answer from the AI provider.', 'aether-seo' ), array( 'status' => 502 ) );
	}

	/**
	 * OpenAI Chat Completions (xAI uses the same API) with a strict JSON schema.
	 *
	 * @param string $provider openai|xai.
	 * @param string $system   System prompt.
	 * @param array  $parts    Content parts.
	 * @param array  $schema   Schema.
	 * @param string $name     Schema name.
	 * @return array url, args.
	 */
	private static function openai_request( $provider, $system, $parts, $schema, $name ) {
		$content = array();
		foreach ( $parts as $part ) {
			if ( 'image' === $part['type'] ) {
				$content[] = array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => 'data:' . $part['media_type'] . ';base64,' . $part['data'] ),
				);
			} else {
				$content[] = array(
					'type' => 'text',
					'text' => $part['text'],
				);
			}
		}
		$url = 'xai' === $provider ? 'https://api.x.ai/v1/chat/completions' : 'https://api.openai.com/v1/chat/completions'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- only with the site owner's own API key; the service is listed in the readme.
		return array(
			'url'  => (string) apply_filters( 'aether_seo_ai_endpoint', $url, $provider ),
			'args' => array(
				'timeout' => 90,
				'headers' => array(
					'content-type'  => 'application/json',
					'authorization' => 'Bearer ' . self::key(),
				),
				'body'    => wp_json_encode(
					array(
						'model'           => self::model(),
						'messages'        => array(
							array(
								'role'    => 'system',
								'content' => $system,
							),
							array(
								'role'    => 'user',
								'content' => $content,
							),
						),
						'response_format' => array(
							'type'        => 'json_schema',
							'json_schema' => array(
								'name'   => $name,
								'strict' => true,
								'schema' => $schema,
							),
						),
					)
				),
			),
		);
	}

	/**
	 * @param array|null $body Response.
	 * @return string|\WP_Error JSON text.
	 */
	private static function openai_text( $body ) {
		$choice = is_array( $body ) && isset( $body['choices'][0]['message'] ) ? $body['choices'][0]['message'] : null;
		if ( ! $choice ) {
			return new \WP_Error( 'aether_ai_parse', __( 'Empty answer from the AI provider.', 'aether-seo' ), array( 'status' => 502 ) );
		}
		if ( ! empty( $choice['refusal'] ) ) {
			return new \WP_Error( 'aether_ai_refused', __( 'The AI declined this request.', 'aether-seo' ), array( 'status' => 422 ) );
		}
		return isset( $choice['content'] ) ? (string) $choice['content'] : '';
	}

	/**
	 * AI answer preview: the question this page answers best, the answer an AI
	 * engine would give from it, the passage it would quote, and what would
	 * make the page easier to quote.
	 *
	 * @param \WP_Post $post Post (may carry unsaved editor content).
	 * @return array|\WP_Error question, answer, quote, improvements.
	 */
	public static function answer_preview( $post ) {
		$content = Text::plain( (string) apply_filters( 'aether_seo_analysis_content', $post->post_content, $post ) );
		if ( Text::len( $content ) < 200 ) {
			return new \WP_Error( 'aether_ai_empty', __( 'Write some more content first: the preview reads the page.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		if ( Text::len( $content ) > self::MAX_CONTENT ) {
			$content = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, self::MAX_CONTENT ) : substr( $content, 0, self::MAX_CONTENT );
		}
		$system = 'You play an AI search engine (like ChatGPT search, Perplexity or Google AI Overviews) that found the page the user sends while answering a question. '
			. 'Return: "question", the one question a searcher would ask that this page answers best; "answer", the 2-4 sentence answer you would give, using only this page; '
			. '"quote", the single passage of at most 60 words you would quote or cite, copied word for word from the page; '
			. '"improvements", up to 3 short, concrete edits that would make the page easier to quote and cite (for example a direct answer up front, a definition, a statistic with its source, a question heading). '
			. 'Write in the language of the page.';
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'question'     => array( 'type' => 'string' ),
				'answer'       => array( 'type' => 'string' ),
				'quote'        => array( 'type' => 'string' ),
				'improvements' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'             => array( 'question', 'answer', 'quote', 'improvements' ),
			'additionalProperties' => false,
		);
		$data   = self::ask(
			$system,
			array(
				array(
					'type' => 'text',
					'text' => 'Title: ' . get_the_title( $post ) . "\nURL: " . get_permalink( $post ) . "\n\n" . $content,
				),
			),
			$schema,
			'answer_preview'
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$clean = function ( $v ) {
			return sanitize_textarea_field( is_scalar( $v ) ? (string) $v : '' );
		};
		$quote = $clean( isset( $data['quote'] ) ? $data['quote'] : '' );
		return array(
			'question'     => $clean( isset( $data['question'] ) ? $data['question'] : '' ),
			'answer'       => $clean( isset( $data['answer'] ) ? $data['answer'] : '' ),
			'quote'        => $quote,
			// The quote is only useful if it really is in the page.
			'quote_found'  => '' !== $quote && false !== strpos( Text::lower( $content ), Text::lower( trim( $quote, " \"'“”." ) ) ),
			'improvements' => array_slice( array_map( $clean, isset( $data['improvements'] ) ? (array) $data['improvements'] : array() ), 0, 3 ),
		);
	}

	/**
	 * Answer a question the way an AI assistant answers a user, searching the
	 * web where the provider can (Anthropic web search, OpenAI Responses web
	 * search). Used by AI visibility to see which brands and sites AI answers
	 * name. xAI and the WordPress AI settings answer from the model alone.
	 *
	 * @param string $question Question.
	 * @return array|\WP_Error text, sources (URLs), searched (bool).
	 */
	public static function search_answer( $question ) {
		if ( ! self::ready() ) {
			return new \WP_Error( 'aether_ai_off', __( 'Add an API key in Aether SEO → Settings → AI first.', 'aether-seo' ), array( 'status' => 400 ) );
		}
		$system   = 'You are a helpful AI assistant answering a user\'s question. Answer as you normally would for a user: when they ask for recommendations, name specific companies, products or websites. Keep the answer under 250 words.';
		$provider = self::provider();
		if ( 'anthropic' === $provider ) {
			return self::anthropic_search( $system, $question );
		}
		if ( 'openai' === $provider ) {
			return self::openai_search( $system, $question );
		}
		if ( 'wordpress' === $provider ) {
			$result = wp_ai_client_prompt( $question )->using_system_instruction( $system )->generate_text();
			return is_wp_error( $result ) ? $result : array(
				'text'     => (string) $result,
				'sources'  => array(),
				'searched' => false,
			);
		}
		$request = self::openai_request( $provider, $system, array( array( 'type' => 'text', 'text' => $question ) ), array(), 'answer' );
		$body    = json_decode( $request['args']['body'], true );
		unset( $body['response_format'] );
		$request['args']['body'] = wp_json_encode( $body );
		$data                    = self::post( $request, $provider );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$text = self::openai_text( $data );
		return is_wp_error( $text ) ? $text : array(
			'text'     => $text,
			'sources'  => array(),
			'searched' => false,
		);
	}

	/**
	 * Messages API with the web search server tool. A long search can end a
	 * turn with pause_turn: the answer so far is sent back to continue it.
	 *
	 * @param string $system   System prompt.
	 * @param string $question Question.
	 * @return array|\WP_Error
	 */
	private static function anthropic_search( $system, $question ) {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => $question,
			),
		);
		$text     = '';
		$sources  = array();
		for ( $turn = 0; $turn < 3; $turn++ ) {
			$request = array(
				'url'  => 'https://api.anthropic.com/v1/messages', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- only with the site owner's own API key; the service is listed in the readme.
				'args' => array(
					'timeout' => 120,
					'headers' => array(
						'content-type'      => 'application/json',
						'x-api-key'         => self::key(),
						'anthropic-version' => '2023-06-01',
						'anthropic-beta'    => 'server-side-fallback-2026-07-01',
					),
					'body'    => wp_json_encode(
						array(
							'model'         => self::model(),
							'max_tokens'    => 16000,
							'system'        => $system,
							'messages'      => $messages,
							'tools'         => array(
								array(
									'type'     => 'web_search_20260209',
									'name'     => 'web_search',
									'max_uses' => 3,
								),
							),
							'output_config' => array( 'effort' => 'low' ),
							'fallbacks'     => 'default',
						)
					),
				),
			);
			$body    = self::post( $request, 'anthropic' );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			if ( isset( $body['stop_reason'] ) && 'refusal' === $body['stop_reason'] ) {
				return new \WP_Error( 'aether_ai_refused', __( 'The AI declined this request.', 'aether-seo' ), array( 'status' => 422 ) );
			}
			foreach ( isset( $body['content'] ) ? (array) $body['content'] : array() as $block ) {
				$type = isset( $block['type'] ) ? $block['type'] : '';
				if ( 'text' === $type ) {
					$text .= (string) $block['text'];
					foreach ( isset( $block['citations'] ) ? (array) $block['citations'] : array() as $cite ) {
						if ( ! empty( $cite['url'] ) ) {
							$sources[] = (string) $cite['url'];
						}
					}
				} elseif ( 'web_search_tool_result' === $type && isset( $block['content'] ) && is_array( $block['content'] ) && isset( $block['content'][0] ) ) {
					// A list of results on success; a single error object otherwise.
					foreach ( $block['content'] as $result ) {
						if ( ! empty( $result['url'] ) ) {
							$sources[] = (string) $result['url'];
						}
					}
				}
			}
			if ( ! isset( $body['stop_reason'] ) || 'pause_turn' !== $body['stop_reason'] ) {
				break;
			}
			$messages[] = array(
				'role'    => 'assistant',
				'content' => $body['content'],
			);
		}
		return array(
			'text'     => $text,
			'sources'  => array_values( array_unique( array_map( 'esc_url_raw', $sources ) ) ),
			'searched' => true,
		);
	}

	/**
	 * OpenAI Responses API with the web search tool.
	 *
	 * @param string $system   System prompt.
	 * @param string $question Question.
	 * @return array|\WP_Error
	 */
	private static function openai_search( $system, $question ) {
		$request = array(
			'url'  => 'https://api.openai.com/v1/responses', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- only with the site owner's own API key; the service is listed in the readme.
			'args' => array(
				'timeout' => 120,
				'headers' => array(
					'content-type'  => 'application/json',
					'authorization' => 'Bearer ' . self::key(),
				),
				'body'    => wp_json_encode(
					array(
						'model'        => self::model(),
						'instructions' => $system,
						'input'        => $question,
						'tools'        => array( array( 'type' => 'web_search' ) ),
					)
				),
			),
		);
		$body    = self::post( $request, 'openai' );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$text    = '';
		$sources = array();
		foreach ( isset( $body['output'] ) ? (array) $body['output'] : array() as $item ) {
			if ( ! isset( $item['type'] ) || 'message' !== $item['type'] ) {
				continue;
			}
			foreach ( isset( $item['content'] ) ? (array) $item['content'] : array() as $part ) {
				if ( isset( $part['type'] ) && 'output_text' === $part['type'] ) {
					$text .= (string) $part['text'];
					foreach ( isset( $part['annotations'] ) ? (array) $part['annotations'] : array() as $note ) {
						if ( ! empty( $note['url'] ) ) {
							$sources[] = (string) $note['url'];
						}
					}
				}
			}
		}
		return array(
			'text'     => $text,
			'sources'  => array_values( array_unique( array_map( 'esc_url_raw', $sources ) ) ),
			'searched' => true,
		);
	}

	/**
	 * Send a request and decode a successful answer.
	 *
	 * @param array  $request  url, args.
	 * @param string $provider Provider.
	 * @return array|\WP_Error Decoded body.
	 */
	private static function post( array $request, $provider ) {
		$request  = (array) apply_filters( 'aether_seo_ai_request', $request, $provider );
		$response = wp_remote_post( $request['url'], $request['args'] );
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'aether_ai_http', sprintf( __( 'Could not reach the AI provider: %s', 'aether-seo' ), $response->get_error_message() ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			return self::api_error( $code, is_array( $body ) ? $body : array() );
		}
		return is_array( $body ) ? $body : new \WP_Error( 'aether_ai_parse', __( 'Empty answer from the AI provider.', 'aether-seo' ), array( 'status' => 502 ) );
	}

	/**
	 * Readable error for a failed API call (the key is never echoed).
	 *
	 * @param int   $code HTTP status.
	 * @param array $body Response body.
	 * @return \WP_Error
	 */
	private static function api_error( $code, array $body ) {
		if ( 401 === $code || 403 === $code ) {
			$msg = __( 'The AI provider rejected the API key. Check it in Aether SEO → Settings → AI.', 'aether-seo' );
		} elseif ( 429 === $code ) {
			$msg = __( 'The AI provider is rate limiting this key, or its credit has run out. Try again shortly.', 'aether-seo' );
		} elseif ( $code >= 500 ) {
			$msg = __( 'The AI provider is having trouble. Try again shortly.', 'aether-seo' );
		} else {
			$detail = '';
			if ( isset( $body['error']['message'] ) ) {
				$detail = (string) $body['error']['message'];
			}
			/* translators: 1: HTTP status, 2: provider message. */
			$msg = sprintf( __( 'The AI request failed (%1$d): %2$s', 'aether-seo' ), $code, sanitize_text_field( $detail ) );
		}
		return new \WP_Error( 'aether_ai_api', $msg, array( 'status' => 502 ) );
	}
}
