<?php

declare(strict_types=1);

use Controllers\UserController;
use Controllers\ChatController;
use Controllers\ContactController;
use Lib\Router;
use function Lib\responseJson;
use Lib\DB;

return static function (Router $router): void {

    // =====================================
    // HEALTH CHECK
    // =====================================

    $router->get('/api/health', static function (): void {
        try {
            $db = DB::getInstance();
            $db->query('SELECT 1');
        } catch (\PDOException $e) {
            responseJson(
                data: ['ok' => false, 'database' => false],
                message: 'Database connection failed: ' . $e->getMessage(),
                statusCode: 500
            );
            return;
        }

        responseJson(
            data: ['ok' => true, 'database' => true],
            message: 'API is running'
        );
    });


    // =====================================
    // USER AUTHENTICATION
    // =====================================

    // Register
    $router->post('/api/users', [UserController::class, 'register']);

    // Login
    $router->post('/api/login', [UserController::class, 'login']);

    // Check session
    $router->get('/api/me', [UserController::class, 'me']);

    // Logout
    $router->post('/api/logout', [UserController::class, 'logout']);

    // Delete my account
    $router->delete('/api/users/me', [UserController::class, 'deleteAccount']);


    // =====================================
    // CONTACTS
    // =====================================

    // Add contact
    $router->post('/api/contacts', [ContactController::class, 'add']);

    // Get all contacts
    $router->get('/api/contacts', [ContactController::class, 'index']);

    // Update contact
    $router->put('/api/contacts/{id}', [ContactController::class, 'update']);

    // Delete contact
    $router->delete('/api/contacts/{id}', [ContactController::class, 'delete']);


    // =====================================
    // CHAT MESSAGES
    // =====================================

    // Send message
    $router->post('/api/chat/messages', [ChatController::class, 'send']);

    // Get conversation history
    $router->get('/api/chat/messages', [ChatController::class, 'conversation']);


    // =====================================
    // IMAGE UPLOAD
    // =====================================

    // Upload image
    $router->post('/api/chat/image', [ChatController::class, 'uploadImage']);

};
