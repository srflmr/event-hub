<?php

namespace App\Support;

use App\Exceptions\AttendanceRefused;
use App\Exceptions\RegistrationRefused;
use App\Exceptions\ReviewRefused;
use App\Exceptions\SubmissionRefused;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns an exception into the error response of the API: a message for people and a stable code for programs.
 *
 * Details of unexpected errors only go to the log, also when debug mode is on.
 */
class ApiError
{
    public static function render(Throwable $e): JsonResponse
    {
        // A refusal is also a ValidationException, so it comes first.
        if ($e instanceof SubmissionRefused) {
            return self::response(409, $e->reason, $e->getMessage());
        }

        if ($e instanceof ValidationException) {
            return self::response(422, 'validation_failed', 'Data yang dikirim tidak valid.', ['errors' => $e->errors()]);
        }

        if ($e instanceof AuthenticationException) {
            return self::response(401, 'unauthenticated', 'Token tidak ada atau tidak berlaku.', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        if ($e instanceof AttendanceRefused) {
            return self::response($e->reason === 'no_account' ? 422 : 409, $e->reason, $e->getMessage());
        }

        if ($e instanceof RegistrationRefused || $e instanceof ReviewRefused) {
            return self::response(match ($e->reason) {
                'not_participant', 'unverified', 'not_eligible', 'not_attended' => 403,
                'not_registered', 'not_waitlisted', 'not_reviewed' => 404,
                // The request is fine, but the event or the participant is in another state.
                default => 409,
            }, $e->reason, $e->getMessage());
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

        [$code, $message] = match ($status) {
            403 => ['forbidden', 'Akses ditolak.'],
            404 => ['not_found', 'Data tidak ditemukan.'],
            405 => ['method_not_allowed', 'Metode HTTP ini tidak didukung.'],
            429 => ['too_many_requests', 'Terlalu banyak permintaan. Tunggu sebentar, lalu coba lagi.'],
            500 => ['server_error', 'Terjadi kesalahan pada server. Coba lagi beberapa saat lagi.'],
            default => ['request_failed', 'Permintaan tidak bisa diproses.'],
        };

        return self::response($status, $code, $message, headers: $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
    }

    /**
     * Refuse an action of a manager or admin that the event does not allow in its current state.
     */
    public static function notPossibleNow(): JsonResponse
    {
        return self::response(409, 'not_possible_now', 'Tindakan ini tidak bisa dilakukan pada keadaan kegiatan saat ini.');
    }

    /**
     * Answer with an error that is not an exception.
     *
     * @param  array<string, mixed>  $extra
     * @param  array<string, mixed>  $headers
     */
    public static function response(int $status, string $code, string $message, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code, ...$extra], $status, $headers);
    }
}
