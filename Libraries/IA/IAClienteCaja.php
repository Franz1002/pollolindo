<?php
// Habla con el servicio de IA de la caja (ia_caja/app.py), en esta misma PC. Si no responde, devuelve null: el
// cierre sigue con la tolerancia y quien le enseña (IACaja::aprender) lo anota
class IAClienteCaja
{
    private $baseUrl;

    // La dirección del servicio sale de la configuración de la instalación
    public function __construct($baseUrl = URL_SERVICIO_IA)
    {
        $this->baseUrl = $baseUrl;
    }

    // $segundos: cuánto se espera la respuesta como mucho. null si no responde; si responde algo que no es del
    // servicio (un error de Python en HTML, u otro programa en ese puerto), status false con lo que pasó
    private function pedir(string $path, ?array $payload, int $segundos)
    {
        $ch = curl_init($this->baseUrl . $path);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            // Como JSON: el servicio no acepta otra cosa (así una página web no le puede mandar datos)
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, $segundos);
        $response = curl_exec($ch);
        $error = curl_errno($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($error || $response === false) {
            return null;
        }
        $datos = json_decode($response, true);
        if (is_array($datos)) {
            return $datos;
        }
        return ['status' => false, 'msg' => 'El servicio de IA respondió algo que no se entiende (código ' . $codigo . ').'];
    }

    // ¿Está prendido? Lo que responde /salud, o null
    public function salud()
    {
        return $this->pedir('/salud', null, 2);
    }

    // Al cerrar la caja: hasta 3 segundos, para no hacer esperar al cierre si la IA está caída
    public function evaluarCierre(array $features)
    {
        return $this->pedir('/evaluar', $features, 3);
    }

    // Aprender con cientos de cierres tarda un par de segundos: se le da un minuto
    public function entrenarModelo(array $historico)
    {
        return $this->pedir('/entrenar', ['historico' => $historico], 60);
    }
}
