<?php
/**
 * LA GÓTICA - Response Helper
 * Estandariza las respuestas JSON de la API
 */

class Response {
    
    /**
     * Enviar respuesta JSON exitosa
     */
    public static function success($data = [], string $message = 'OK', int $code = 200): void {
        self::send([
            'success' => true,
            'message' => $message,
            'data'    => $data,
            'timestamp' => date('c')
        ], $code);
    }
    
    /**
     * Enviar respuesta JSON con error
     */
    public static function error(string $message, int $code = 400, $errors = null): void {
        $response = [
            'success' => false,
            'message' => $message,
            'timestamp' => date('c')
        ];
        
        if ($errors !== null) {
            $response['errors'] = $errors;
        }
        
        self::send($response, $code);
    }
    
    /**
     * Enviar respuesta paginada
     */
    public static function paginated(array $data, int $total, int $page, int $perPage): void {
        self::send([
            'success' => true,
            'data'    => $data,
            'pagination' => [
                'total'     => $total,
                'page'      => $page,
                'perPage'   => $perPage,
                'totalPages'=> ceil($total / $perPage)
            ],
            'timestamp' => date('c')
        ]);
    }
    
    /**
     * Enviar respuesta JSON y terminar ejecución
     */
    private static function send(array $data, int $code = 200): void {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
