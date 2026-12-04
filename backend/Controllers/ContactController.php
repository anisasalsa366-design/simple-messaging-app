<?php

declare(strict_types=1);

namespace Controllers;

use Lib\Validator;
use Models\Chat;
use Models\Contact;
use Models\User;
use function Lib\responseJson;

class ContactController
{
    // Memastikan pengguna sudah login, lalu mengembalikan ID-nya
    private static function requireUserId(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!isset($_SESSION['user_id'])) {
            responseJson(
                statusCode: 401,
                message: 'You are not logged in'
            );
        }

        return (string) $_SESSION['user_id'];
    }

    // Membaca & memvalidasi body JSON untuk tambah/ubah kontak
    private static function readContactInput(): array
    {
        $input = json_decode((string) file_get_contents('php://input'), true);

        if (!is_array($input)) {
            responseJson(
                statusCode: 400,
                message: 'Invalid request data'
            );
        }

        $contactName = $input['contact_name'] ?? '';
        $phone = $input['phone'] ?? '';

        $contactName = is_string($contactName) ? trim($contactName) : '';
        $phone = is_string($phone) ? trim($phone) : '';

        if ($phone === '') {
            responseJson(
                statusCode: 422,
                message: 'Phone number is required'
            );
        }

        // Nama tidak boleh kosong dan tidak boleh berisi angka
        $nameError = Validator::nameError($contactName);
        if ($nameError !== null) {
            responseJson(statusCode: 422, message: $nameError);
        }

        // Nomor HP tidak boleh berisi huruf
        $phoneError = Validator::phoneError($phone);
        if ($phoneError !== null) {
            responseJson(statusCode: 422, message: $phoneError);
        }

        $phone = Validator::cleanPhone($phone);

        return [$contactName, $phone];
    }

    // Verifikasi relasi kontak: nomor harus milik pengguna terdaftar (dan bukan nomor sendiri)
    private static function assertRegisteredPhone(string $userId, string $phone): void
    {
        $registered = User::findByPhone($phone);

        if ($registered === null) {
            responseJson(
                statusCode: 404,
                message: 'Phone number is not registered'
            );
        }

        if ((string) $registered['id'] === $userId) {
            responseJson(
                statusCode: 422,
                message: 'You cannot add your own phone number'
            );
        }
    }

    // CREATE - Menambahkan kontak
    public static function add(): void
    {
        $userId = self::requireUserId();

        [$contactName, $phone] = self::readContactInput();

        try {
            self::assertRegisteredPhone($userId, $phone);

            $id = Contact::add($userId, $contactName, $phone);

            responseJson(
                data: [
                    'id' => $id,
                    'contact_name' => $contactName,
                    'phone' => $phone
                ],
                statusCode: 201,
                message: 'Contact added successfully'
            );

        } catch (\PDOException $e) {

            if ($e->getCode() === '23000') {
                responseJson(
                    statusCode: 409,
                    message: 'Contact already exists'
                );
            }

            responseJson(
                statusCode: 500,
                message: 'Failed to add contact'
            );
        }
    }

    // READ - Mengambil daftar kontak
    public static function index(): void
    {
        $userId = self::requireUserId();

        try {
            $contacts = Contact::getAll($userId);

            // Pesan terakhir + jumlah belum dibaca per kontak (gaya WhatsApp)
            $summary = Chat::summaryFor($userId);

            foreach ($contacts as &$contact) {
                $contactUserId = (string) ($contact['contact_user_id'] ?? '');
                $last = $summary['last'][$contactUserId] ?? null;

                $contact['unread_count'] = $summary['unread'][$contactUserId] ?? 0;
                $contact['last_message'] = $last === null ? null : [
                    'text' => $last['message'],
                    'has_image' => (bool) $last['has_image'],
                    'from_me' => (string) $last['user_id'] === $userId,
                    'created_at' => $last['created_at']
                ];

                unset($contact['contact_user_id']);
            }
            unset($contact);

            responseJson(
                data: $contacts,
                statusCode: 200,
                message: 'Contacts retrieved successfully'
            );

        } catch (\PDOException $e) {

            responseJson(
                statusCode: 500,
                message: 'Failed to retrieve contacts'
            );
        }
    }

    // UPDATE - Mengubah nama / nomor kontak milik sendiri
    public static function update(string $id): void
    {
        $userId = self::requireUserId();
        $contactId = (int) $id;

        [$contactName, $phone] = self::readContactInput();

        try {
            // Kontak harus ada dan milik pengguna yang sedang login
            if (Contact::findById($userId, $contactId) === null) {
                responseJson(
                    statusCode: 404,
                    message: 'Contact not found'
                );
            }

            self::assertRegisteredPhone($userId, $phone);

            Contact::update($userId, $contactId, $contactName, $phone);

            responseJson(
                data: [
                    'id' => $contactId,
                    'contact_name' => $contactName,
                    'phone' => $phone
                ],
                statusCode: 200,
                message: 'Contact updated successfully'
            );

        } catch (\PDOException $e) {

            if ($e->getCode() === '23000') {
                responseJson(
                    statusCode: 409,
                    message: 'Contact already exists'
                );
            }

            responseJson(
                statusCode: 500,
                message: 'Failed to update contact'
            );
        }
    }

    // DELETE - Menghapus kontak milik sendiri
    public static function delete(string $id): void
    {
        $userId = self::requireUserId();
        $contactId = (int) $id;

        try {
            if (!Contact::delete($userId, $contactId)) {
                responseJson(
                    statusCode: 404,
                    message: 'Contact not found'
                );
            }

            responseJson(
                data: [],
                statusCode: 200,
                message: 'Contact deleted successfully'
            );

        } catch (\PDOException $e) {

            responseJson(
                statusCode: 500,
                message: 'Failed to delete contact'
            );
        }
    }
}
