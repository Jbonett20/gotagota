<?php
/**
 * LA GÓTICA - Validator Helper
 * Validación de datos de entrada y schemas JSON
 */

class Validator {
    
    private array $errors = [];
    private array $data = [];
    
    /**
     * Validar datos contra un schema de reglas
     * 
     * Ejemplo de reglas:
     * [
     *   'nombre' => 'required|min:3|max:100',
     *   'email'  => 'required|email',
     *   'monto'  => 'required|numeric|min:1|max:999999999',
     *   'rol'    => 'required|in:admin,collector'
     * ]
     */
    public function validate(array $data, array $rules): bool {
        $this->errors = [];
        $this->data = $data;
        
        foreach ($rules as $field => $ruleString) {
            $rules = explode('|', $ruleString);
            
            foreach ($rules as $rule) {
                $params = [];
                
                if (str_contains($rule, ':')) {
                    [$rule, $paramStr] = explode(':', $rule, 2);
                    $params = explode(',', $paramStr);
                }
                
                $this->applyRule($field, $rule, $params);
            }
        }
        
        return empty($this->errors);
    }
    
    /**
     * Aplicar una regla a un campo
     */
    private function applyRule(string $field, string $rule, array $params): void {
        $value = $this->data[$field] ?? null;
        $label = str_replace('_', ' ', $field);
        $label = ucfirst($label);
        
        switch ($rule) {
            case 'required':
                if ($value === null || $value === '' || $value === []) {
                    $this->errors[$field][] = "$label es obligatorio";
                }
                break;
                
            case 'email':
                if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[$field][] = "$label no es un email válido";
                }
                break;
                
            case 'numeric':
                if ($value !== null && $value !== '' && !is_numeric($value)) {
                    $this->errors[$field][] = "$label debe ser un número";
                }
                break;
                
            case 'min':
                if ($value !== null && $value !== '') {
                    if (is_numeric($value) && (float)$value < (float)$params[0]) {
                        $this->errors[$field][] = "$label debe ser mínimo $params[0]";
                    } elseif (is_string($value) && strlen($value) < (int)$params[0]) {
                        $this->errors[$field][] = "$label debe tener al menos $params[0] caracteres";
                    }
                }
                break;
                
            case 'max':
                if ($value !== null && $value !== '') {
                    // Para strings, max = longitud máxima de caracteres
                    if (is_string($value) && strlen($value) > (int)$params[0]) {
                        $this->errors[$field][] = "$label debe tener máximo $params[0] caracteres";
                    }
                }
                break;
                
            case 'in':
                if ($value !== null && $value !== '' && !in_array((string)$value, $params, true)) {
                    $this->errors[$field][] = "$label debe ser uno de: " . implode(', ', $params);
                }
                break;
                
            case 'integer':
                if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_INT)) {
                    $this->errors[$field][] = "$label debe ser un número entero";
                }
                break;
                
            case 'boolean':
                if ($value !== null && $value !== '' && !in_array($value, [true, false, 'true', 'false', 0, 1, '0', '1'], true)) {
                    $this->errors[$field][] = "$label debe ser verdadero o falso";
                }
                break;
                
            case 'date':
                if ($value !== null && $value !== '' && !strtotime($value)) {
                    $this->errors[$field][] = "$label no es una fecha válida";
                }
                break;
                
            case 'time':
                if ($value !== null && $value !== '' && !preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $value)) {
                    $this->errors[$field][] = "$label no es una hora válida (HH:MM)";
                }
                break;
                
            case 'uuid':
                if ($value !== null && $value !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value)) {
                    $this->errors[$field][] = "$label no es un UUID válido";
                }
                break;
                
            case 'digits':
                if ($value !== null && $value !== '' && !preg_match('/^[0-9]+$/', $value)) {
                    $this->errors[$field][] = "$label debe contener solo números";
                }
                break;
        }
    }
    
    /**
     * Obtener errores de validación
     */
    public function getErrors(): array {
        return $this->errors;
    }
    
    /**
     * Obtener el primer error
     */
    public function getFirstError(): string {
        $first = reset($this->errors);
        return is_array($first) ? $first[0] : '';
    }
    
    /**
     * Validar que venga el token CSRF
     */
    public static function validateCsrfInput(): bool {
        $headers = getallheaders();
        $token = $headers['X-CSRF-Token'] ?? $_POST['csrf_token'] ?? '';
        return Security::validateCsrfToken($token);
    }
}
