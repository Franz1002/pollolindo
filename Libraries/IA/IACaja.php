<?php
// La IA de la caja (el servicio ia_caja/app.py): las variables de un cierre, las mismas al cerrar y al aprender, y lo
// que la hace aprender. Al cerrar, Caja le pide su opinión (si el servicio no responde, rige la tolerancia). Para
// aprender, la tarea de cada mañana (herramientas/pronosticar.php, después del pronóstico) le manda los cierres hasta
// la noche anterior: así cada cierre recibe la opinión de una IA que aprendió con todos los cierres anteriores, igual
// que en la evaluación de los controles de la caja (ia_caja/evaluacion/evaluar_detectores.py). Cómo salió cada
// intento queda en configuracion (ia_caja_*), como el pronóstico y el respaldo
require_once __DIR__ . '/IAClienteCaja.php';
require_once __DIR__ . '/../../Models/CajaModel.php';
require_once __DIR__ . '/../../Models/ConfiguracionModel.php';

class IACaja
{
    // Cierres que hacen falta para aprender (los mismos que pide el servicio)
    const MINIMO_CIERRES = 15;
    // Segundos que se espera a que el servicio responda antes de enseñarle: si la PC se acaba de prender, la tarea de
    // cada mañana y el servicio arrancan juntos
    const ESPERA = 90;
    // Segundos entre una pregunta y otra mientras se espera
    const PAUSA = 5;
    // La tarea de Windows que arranca el servicio al iniciar sesión (la crea herramientas/programar_ia_caja.ps1)
    const TAREA = 'Chicken Lindo - IA de la caja';
    // Lo que dice Inicio ("Para mirar hoy") cuando la IA no está aprendiendo
    const AVISO = 'Revisar la IA de la caja';

    // Las variables de un cierre (una fila de CajaModel::datosParaLaIA), en el orden de VARIABLES de ia_caja/app.py.
    // Salen de lo que pasó en el turno, no de lo que debía haber en el cajón: así se comparan igual las cajas con y
    // sin cambio inicial. Lo que no se pudo comparar con el pronóstico cuenta como 1 (lo esperado); para aprender
    // solo entran cierres comparados (CajaModel::datosParaLaIA), así que ese 1 solo aparece al opinar
    public static function variables(array $fila): array
    {
        $tickets = (int) $fila['cantidad_tickets'];
        $vendido = (float) $fila['total_vendido'];
        $efectivo = (float) $fila['ventas_efectivo'];
        $p50 = $fila['p50'] === null ? 0.0 : (float) $fila['p50'];
        return [
            'diferencia_relativa' => $efectivo > 0 ? round((float) $fila['diferencia'] / $efectivo, 4) : 0,
            'cantidad_tickets' => $tickets,
            'ticket_promedio' => $tickets > 0 ? round($vendido / $tickets, 2) : 0,
            'descuentos_bs' => round((float) $fila['descuentos_bs'], 2),
            'anuladas' => (int) $fila['anuladas'],
            'parte_qr' => $vendido > 0 ? round((float) $fila['ventas_qr'] / $vendido, 4) : 0,
            'salidas_bs' => round((float) $fila['total_salidas'], 2),
            'ventas_vs_pronostico' => $p50 > 0 ? round((int) $fila['presas'] / $p50, 4) : 1,
            'duracion_turno_horas' => round((float) $fila['duracion_turno_horas'], 2),
            'hora_cierre' => round((float) $fila['hora_cierre'], 2),
        ];
    }

    // Le enseña a la IA con los cierres de ahora. Devuelve ['ok' => bool, 'msg' => texto para la persona]. Con menos
    // de MINIMO_CIERRES no es un error: ok, y dice cuántos hay. $espera: los segundos que se espera al servicio.
    // Cada vez que corre lo anota (ia_caja_corrio), aprenda o no: así se sabe si la tarea de cada mañana está
    // corriendo. Nunca corta a quien la llama: un error inesperado (de la base, por ejemplo) se anota como una falla
    public static function aprender(int $espera = self::ESPERA): array
    {
        try {
            $filas = (new CajaModel())->datosParaLaIA();
            if (count($filas) < self::MINIMO_CIERRES) {
                self::guardar(['ia_caja_corrio' => date('Y-m-d H:i:s')]);
                return ['ok' => true, 'msg' => self::textoDeFaltan(count($filas))];
            }
            $cliente = new IAClienteCaja();
            $limite = time() + max(0, $espera);
            while ($cliente->salud() === null && time() < $limite) {
                sleep(min(self::PAUSA, max(1, $limite - time())));
            }
            $respuesta = $cliente->entrenarModelo(array_map([self::class, 'variables'], $filas));
            if ($respuesta === null) {
                $problema = 'El servicio de IA no responde.';
            } elseif (empty($respuesta['status'])) {
                $problema = is_string($respuesta['msg'] ?? null) && $respuesta['msg'] !== '' ? $respuesta['msg'] : 'El servicio de IA no pudo aprender.';
            } else {
                $problema = '';
            }
            $ahora = date('Y-m-d H:i:s');
            if ($problema !== '') {
                self::guardar(['ia_caja_corrio' => $ahora, 'ia_caja_fallo' => $ahora, 'ia_caja_motivo' => mb_substr($problema, 0, 250)]);
                return ['ok' => false, 'msg' => 'La IA de la caja no aprendió. ' . $problema];
            }
            self::guardar(['ia_caja_corrio' => $ahora, 'ia_caja_bien' => $ahora, 'ia_caja_cierres' => (string) count($filas)]);
            return ['ok' => true, 'msg' => 'La IA de la caja aprendió con ' . count($filas) . ' cierres.'];
        } catch (\Throwable $e) {
            // El detalle va al registro de PHP; en la base, si responde, queda la falla (Inicio y Reportes la muestran)
            error_log('La IA de la caja no aprendió: ' . $e->getMessage());
            $problema = 'Hubo un error inesperado (el detalle está en el registro de PHP).';
            try {
                $ahora = date('Y-m-d H:i:s');
                self::guardar(['ia_caja_corrio' => $ahora, 'ia_caja_fallo' => $ahora, 'ia_caja_motivo' => $problema]);
            } catch (\Throwable $e) {
                // Sin base no se puede anotar: lo dice la respuesta
            }
            return ['ok' => false, 'msg' => 'La IA de la caja no aprendió. ' . $problema];
        }
    }

    // "La IA de la caja empieza a aprender cuando haya 15 cierres comparados con el pronóstico (hay 4)."
    public static function textoDeFaltan(int $hay): string
    {
        return 'La IA de la caja empieza a aprender cuando haya ' . self::MINIMO_CIERRES . ' cierres comparados con el pronóstico (hay ' . $hay . ').';
    }

    // Cómo salió: la última vez que corrió (aprendiera o no), el último bueno (cuándo y con cuántos cierres) y el
    // último que falló (cuándo y por qué)
    public static function estado(): array
    {
        $config = new ConfiguracionModel();
        return [
            'corrio' => $config->leerValor('ia_caja_corrio'),
            'bien' => $config->leerValor('ia_caja_bien'),
            'cierres' => (int) $config->leerValor('ia_caja_cierres', '0'),
            'fallo' => $config->leerValor('ia_caja_fallo'),
            'motivo' => $config->leerValor('ia_caja_motivo'),
        ];
    }

    // Lo que tiene que mirar el administrador ('' si nada), cuando ya hay cierres para aprender ($paraAprender): la
    // tarea de cada mañana no corre desde antes de anteayer (o nunca corrió), o su último intento falló. Con menos
    // cierres no avisa: todavía no hay nada que aprender
    public static function aviso(array $estado, int $paraAprender, string $hoy): string
    {
        if ($paraAprender < self::MINIMO_CIERRES) {
            return '';
        }
        return self::sinCorrer($estado, $hoy) || self::fallo($estado) ? self::AVISO : '';
    }

    // La frase de Reportes, arriba de la lista de arqueos: cómo está la IA de la caja y, si hace falta, qué hacer.
    // ['texto' => ..., 'alerta' => bool]
    public static function frase(array $estado, int $paraAprender, string $hoy): array
    {
        if ($paraAprender < self::MINIMO_CIERRES) {
            return ['texto' => self::textoDeFaltan($paraAprender) . ' Mientras tanto, cada cierre se revisa con la tolerancia (y, cuando ya hay pronóstico, con las ventas bajas).',
                'alerta' => false];
        }
        $aprendio = $estado['bien'] === '' ? '' : 'La IA de la caja aprendió el ' . formatoFecha($estado['bien']) . ' con ' . $estado['cierres'] . ' cierres';
        if (self::sinCorrer($estado, $hoy)) {
            // Si la PC estuvo apagada, la tarea atrasada corre apenas se prende (y el aviso se va solo)
            return ['texto' => ($aprendio === '' ? 'La IA de la caja todavía no aprendió' : $aprendio . ' y desde entonces no volvió a aprender')
                . ': la tarea de cada mañana no está corriendo. Si la PC estuvo apagada, se pone al día sola unos minutos después de prenderla; si no, avisa a quien instaló el sistema.',
                'alerta' => true];
        }
        if (self::fallo($estado)) {
            // Reiniciar no la hace aprender ese mismo día: la tarea de cada mañana ya corrió y vuelve a intentarlo mañana
            return ['texto' => 'La IA de la caja no aprendió el ' . formatoFecha($estado['fallo']) . ': ' . rtrim($estado['motivo'], '.')
                . '. Lo vuelve a intentar mañana temprano; si mañana sigue igual, reinicia la PC y, si aun así sigue, avisa a quien instaló el sistema.', 'alerta' => true];
        }
        if ($aprendio === '') {
            return ['texto' => 'La IA de la caja todavía no aprendió: aprende cada mañana, con los cierres hasta la noche anterior.', 'alerta' => false];
        }
        return ['texto' => $aprendio . '; opina en cada cierre.', 'alerta' => false];
    }

    // ¿La tarea de cada mañana dejó de correr? La última vez que corrió (aprendiera o no) fue antes de anteayer, o nunca.
    // Lo anotado antes de que existiera ia_caja_corrio (el último bueno o la última falla) también cuenta como corrida
    private static function sinCorrer(array $estado, string $hoy): bool
    {
        $ultima = max($estado['corrio'], $estado['bien'], $estado['fallo']);
        return $ultima === '' || substr($ultima, 0, 10) < date('Y-m-d', strtotime("$hoy -2 days"));
    }

    // ¿El último intento falló (y no hubo uno bueno después)?
    private static function fallo(array $estado): bool
    {
        return $estado['fallo'] !== '' && $estado['fallo'] > $estado['bien'];
    }

    // ¿Está programada en Windows la tarea que arranca el servicio? null si no se pudo saber
    public static function programado(): ?bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return null;
        }
        $proceso = proc_open(['schtasks', '/Query', '/TN', self::TAREA], [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']],
            $tuberias, null, null, ['bypass_shell' => true]);
        return is_resource($proceso) ? proc_close($proceso) === 0 : null;
    }

    private static function guardar(array $valores): void
    {
        $config = new ConfiguracionModel();
        foreach ($valores as $clave => $valor) {
            $config->guardarValor($clave, $valor);
        }
    }
}
