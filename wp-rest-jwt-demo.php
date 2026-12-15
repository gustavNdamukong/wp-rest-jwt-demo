<?php
/*
Plugin Name: REST API Auth Demo: JWT
Description: Log in once to get a JSON Web Token, then call protected REST API endpoints with it.
Version: 1.0
Author: Gus
License: GPL-2.0-or-later
*/

if (!defined('ABSPATH')) exit;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

class JwtDemo
{
    function __construct()
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
        add_filter('determine_current_user', [$this, 'userFromToken'], 20);
    }

    function registerRoutes()
    {
        register_rest_route('jwtdemo/v1', '/token', [
            'methods' => 'POST',
            'callback' => [$this, 'issueToken'],
            'permission_callback' => '__return_true'
        ]);

        register_rest_route('jwtdemo/v1', '/me', [
            'methods' => 'GET',
            'callback' => [$this, 'me'],
            'permission_callback' => 'is_user_logged_in'
        ]);

        register_rest_route('jwtdemo/v1', '/admin-only', [
            'methods' => 'GET',
            'callback' => [$this, 'adminOnly'],
            'permission_callback' => [$this, 'isAdmin']
        ]);
    }

    // 1. Log in once with username + password, and get a token back
    function issueToken($request)
    {
        if (!defined('JWT_DEMO_SECRET')) {
            return new WP_Error('jwt_not_configured', 'JWT_DEMO_SECRET is missing from wp-config.php', ['status' => 500]);
        }

        $user = wp_authenticate($request['username'], $request['password']);

        if (is_wp_error($user)) {
            return new WP_Error('jwt_bad_login', 'Wrong username or password', ['status' => 403]);
        }

        $now = time();
        $token = $this->createToken([
            'iss' => home_url(),
            'iat' => $now,
            'exp' => $now + HOUR_IN_SECONDS,
            'sub' => $user->ID
        ]);

        // the 'signed_with' argument shows which one signed the token
        return rest_ensure_response([
            'token' => $token,
            'expires_in' => HOUR_IN_SECONDS,
            'signed_with' => $this->usingLibrary() ? 'firebase/php-jwt' : 'hand-written code'
        ]);
    }

    // 2. On every request: if a valid token was sent, its user becomes the current user
    function userFromToken($userId)
    {
        if ($userId) {
            return $userId;
        }

        $header = $this->authorizationHeader();

        if (stripos($header, 'Bearer ') !== 0) {
            return $userId;
        }

        $payload = $this->verifyToken(substr($header, 7));

        return $payload ? (int) $payload['sub'] : $userId;
    }

    // 3. The protected endpoints (the same as in the Application Passwords plugin)
    function isAdmin()
    {
        return current_user_can('manage_options');
    }

    function me()
    {
        $user = wp_get_current_user();

        return rest_ensure_response([
            'id' => $user->ID,
            'username' => $user->user_login,
            'roles' => $user->roles
        ]);
    }

    function adminOnly()
    {
        return rest_ensure_response(['message' => 'Hello, administrator. Only you can see this.']);
    }

    function usingLibrary()
    {
        return class_exists(JWT::class);
    }

    function createToken($payload)
    {
        if ($this->usingLibrary()) {
            return JWT::encode($payload, JWT_DEMO_SECRET, 'HS256');
        }

        return $this->createTokenByHand($payload);
    }

    function verifyToken($token)
    {
        if (!defined('JWT_DEMO_SECRET')) {
            return false;
        }

        if (!$this->usingLibrary()) {
            return $this->verifyTokenByHand($token);
        }

        try {
            $payload = (array) JWT::decode($token, new Key(JWT_DEMO_SECRET, 'HS256'));
        } catch (Exception $e) {
            return false;
        }

        return empty($payload['sub']) ? false : $payload;
    }

    // 4. The JWT itself: make one, and check one
    function createTokenByHand($payload)
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->base64UrlEncode(json_encode($payload));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', "$header.$body", JWT_DEMO_SECRET, true));

        return "$header.$body.$signature";
    }

    function verifyTokenByHand($token)
    {
        if (!defined('JWT_DEMO_SECRET')) {
            return false;
        }

        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return false;
        }

        [$header, $body, $signature] = $parts;

        $expected = $this->base64UrlEncode(hash_hmac('sha256', "$header.$body", JWT_DEMO_SECRET, true));

        if (!hash_equals($expected, $signature)) {
            return false;
        }

        $headerData = json_decode($this->base64UrlDecode($header), true);

        if (($headerData['alg'] ?? '') !== 'HS256') {
            return false;
        }

        $payload = json_decode($this->base64UrlDecode($body), true);
        if (empty($payload['sub']) || empty($payload['exp']) || $payload['exp'] < time()) {
            return false;
        }

        return $payload;
    }

    function authorizationHeader()
    {
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            return $_SERVER['HTTP_AUTHORIZATION'];
        }

        if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        return '';
    }

    function base64UrlEncode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    function base64UrlDecode($data)
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}

$jwtDemo = new JwtDemo();
