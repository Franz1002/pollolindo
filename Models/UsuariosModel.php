<?php
// Los usuarios del sistema. Nunca se borran (se dan de baja) y su contraseña nunca va al navegador.
// Lo que cambia a alguien se guarda en una transacción que bloquea, en orden de número, la fila de quien guarda
// y la del usuario, y revisa que quien guarda siga siendo administrador: así dos administradores que se quitan
// el rol al mismo tiempo no dejan el sistema sin ninguno (el segundo encuentra que ya no lo es)
class UsuariosModel extends Mysql
{
    private const YA_NO_ADMIN = 'Ya no eres administrador (alguien te cambió el rol o te dio de baja): no se guardó nada.';

    public function __construct()
    {
        parent::__construct();
    }

    // Todos, también los dados de baja (se reactivan desde Editar)
    public function selectUsuarios(): array
    {
        $sql = "SELECT u.id, u.nombre, u.apellido, u.cedula, u.celular, u.tipo, u.estado, u.cambiar_clave, t.nombre_tipo AS rol
                FROM usuario u
                INNER JOIN tipo t ON t.id_tipo = u.tipo
                ORDER BY u.id";
        return $this->select_all($sql);
    }

    // Lo que muestra la ventana Editar. La contraseña cifrada solo sirve para la huella: no sale de aquí al navegador
    public function usuario(int $id): ?array
    {
        $fila = $this->select("SELECT id, nombre, apellido, cedula, celular, tipo, estado, password FROM usuario WHERE id = ?", [$id]);
        return $fila ?: null;
    }

    // Huella de lo que muestra la ventana Editar y de la contraseña cifrada (que no se muestra): si algo de eso cambia
    // mientras la ventana está abierta (también si otra persona le puso una temporal o si eligió la suya), no se
    // guarda encima. Así, la misma contraseña temporal enviada otra vez no se vuelve a cifrar (yaEstaAsi)
    public static function huella(array $fila): string
    {
        $datos = [$fila['nombre'], $fila['apellido'], $fila['cedula'], $fila['celular'] === null ? null : (int) $fila['celular'],
            (int) $fila['tipo'], (int) $fila['estado'], $fila['password']];
        return substr(hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    // Alta: activo y con contraseña temporal (al entrar, elige la suya)
    public function registrar(int $yo, array $datos, #[\SensitiveParameter] string $hashClave): array
    {
        return $this->transaccion(function () use ($yo, $datos, $hashClave) {
            $filas = $this->bloquear([$yo]);
            if (!$this->esAdminActivo($filas[$yo] ?? null)) {
                return ['status' => false, 'msg' => self::YA_NO_ADMIN];
            }
            $ocupada = $this->cedulaOcupada($datos['cedula'], 0);
            if ($ocupada !== null) {
                return $ocupada;
            }
            try {
                $id = $this->insert(
                    "INSERT INTO usuario (nombre, apellido, password, cambiar_clave, cedula, celular, tipo, estado) VALUES (?, ?, ?, 1, ?, ?, ?, 1)",
                    [$datos['nombre'], $datos['apellido'], $hashClave, $datos['cedula'], $datos['celular'], $datos['tipo']]
                );
            } catch (PDOException $e) {
                // La misma cédula guardada en este mismo instante por otra persona: la base no admite la segunda
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    return $this->cedulaOcupada($datos['cedula'], 0, true) ?? self::cedulaRepetida(null);
                }
                throw $e;
            }
            return ['status' => true, 'id' => (int) $id];
        });
    }

    // Edición. Con $hashClave, la contraseña pasa a ser esa temporal. Al editarse a sí mismo, el rol y el estado
    // no cambian. Si el usuario cambió desde que se abrió la ventana ($version), no se guarda nada
    public function actualizar(int $yo, int $id, string $version, array $datos, #[\SensitiveParameter] ?string $hashClave, #[\SensitiveParameter] ?string $clave): array
    {
        return $this->transaccion(function () use ($yo, $id, $version, $datos, $hashClave, $clave) {
            $filas = $this->bloquear([$yo, $id]);
            if (!$this->esAdminActivo($filas[$yo] ?? null)) {
                return ['status' => false, 'msg' => self::YA_NO_ADMIN];
            }
            $actual = $filas[$id] ?? null;
            if ($actual === null) {
                return ['status' => false, 'msg' => 'El usuario no existe.'];
            }
            if ($id === $yo) {
                $datos['tipo'] = (int) $actual['tipo'];
                $datos['estado'] = (int) $actual['estado'];
            }
            if (self::huella($actual) !== $version) {
                // El mismo guardado enviado otra vez (la respuesta anterior no llegó): ya está hecho
                if ($this->yaEstaAsi($actual, $datos, $clave)) {
                    return ['status' => true, 'clave_nueva' => $clave !== null, 'baja' => false];
                }
                return ['status' => false, 'cambio' => true,
                    'msg' => 'Este usuario cambió mientras la ventana estaba abierta (lo guardó otra persona u otra pestaña). La ventana ya muestra cómo quedó: revisa y vuelve a guardar.'];
            }
            $ocupada = $this->cedulaOcupada($datos['cedula'], $id);
            if ($ocupada !== null) {
                return $ocupada;
            }
            if ((int) $actual['estado'] === 1 && $datos['estado'] === 0) {
                $caja = $this->cajaAbierta($actual, 'estado');
                if ($caja !== null) {
                    return $caja;
                }
            }
            $sql = "UPDATE usuario SET nombre = ?, apellido = ?, cedula = ?, celular = ?, tipo = ?, estado = ?"
                . ($hashClave !== null ? ", password = ?, cambiar_clave = 1" : '') . " WHERE id = ?";
            $valores = [$datos['nombre'], $datos['apellido'], $datos['cedula'], $datos['celular'], $datos['tipo'], $datos['estado']];
            if ($hashClave !== null) {
                $valores[] = $hashClave;
            }
            $valores[] = $id;
            try {
                $this->update($sql, $valores);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    return $this->cedulaOcupada($datos['cedula'], $id, true) ?? self::cedulaRepetida(null);
                }
                throw $e;
            }
            return ['status' => true, 'clave_nueva' => $hashClave !== null, 'baja' => (int) $actual['estado'] === 1 && $datos['estado'] === 0];
        });
    }

    // No se borra: queda dado de baja (estado 0), así se conservan sus ventas, cajas y movimientos
    public function darDeBaja(int $yo, int $id): array
    {
        if ($id === $yo) {
            return ['status' => false, 'msg' => 'No puedes darte de baja a ti mismo.'];
        }
        return $this->transaccion(function () use ($yo, $id) {
            $filas = $this->bloquear([$yo, $id]);
            if (!$this->esAdminActivo($filas[$yo] ?? null)) {
                return ['status' => false, 'msg' => self::YA_NO_ADMIN];
            }
            if (!isset($filas[$id])) {
                return ['status' => false, 'msg' => 'El usuario no existe.'];
            }
            if ((int) $filas[$id]['estado'] !== 1) {
                return ['status' => true, 'msg' => 'Ya estaba dado de baja.'];
            }
            $caja = $this->cajaAbierta($filas[$id]);
            if ($caja !== null) {
                return $caja;
            }
            $this->update("UPDATE usuario SET estado = 0 WHERE id = ?", [$id]);
            return ['status' => true];
        });
    }

    // Bloquea las filas, siempre en orden de número (dos transacciones que bloquean las mismas filas no se
    // trancan entre sí: una espera a la otra), y las devuelve por número
    private function bloquear(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);
        $filas = [];
        foreach ($ids as $id) {
            $fila = $this->select(
                "SELECT id, nombre, apellido, cedula, celular, tipo, estado, password, cambiar_clave FROM usuario WHERE id = ? FOR UPDATE",
                [$id]
            );
            if ($fila) {
                $filas[(int) $fila['id']] = $fila;
            }
        }
        return $filas;
    }

    // Quien tiene una caja abierta no se da de baja: solo esa persona la puede cerrar (el cierre es a ciegas y queda a
    // su nombre) y, de baja, ya no podría entrar a hacerlo. Se lee sin bloquear la caja: el cierre bloquea la caja y
    // después espera la fila del usuario, que esta transacción ya tiene; bloquearla aquí trabaría a los dos
    private function cajaAbierta(array $usuario, string $campo = ''): ?array
    {
        $caja = $this->select("SELECT id_caja, fecha_apertura FROM caja WHERE usuario_id = ? AND estado = 'abierta' ORDER BY id_caja LIMIT 1", [(int) $usuario['id']]);
        if (!$caja) {
            return null;
        }
        $respuesta = ['status' => false,
            'msg' => $usuario['nombre'] . ' ' . $usuario['apellido'] . ' tiene la caja N.º ' . str_pad((string) $caja['id_caja'], 6, '0', STR_PAD_LEFT)
                . ' abierta desde el ' . formatoFecha($caja['fecha_apertura']) . ': primero tiene que cerrarla. Si ya no está y no quieres que entre'
                . ' al sistema, ponle una contraseña temporal nueva (Editar).'];
        if ($campo !== '') {
            $respuesta['campo'] = $campo;
        }
        return $respuesta;
    }

    private function esAdminActivo(?array $fila): bool
    {
        return $fila !== null && (int) $fila['tipo'] === 1 && (int) $fila['estado'] === 1;
    }

    // Si la cédula ya es de otra persona, el error para el campo "cedula" (con su nombre); si no, null.
    // Antes de guardar se lee sin bloquear (bloquear un hueco antes de insertar puede trancar a dos personas que
    // guardan la misma cédula a la vez); la base igual rechaza la segunda (1062) y entonces se vuelve a leer con
    // bloqueo, que ve lo último que se guardó
    private function cedulaOcupada(string $cedula, int $salvo, bool $loUltimo = false): ?array
    {
        $otro = $this->select("SELECT nombre, apellido, estado FROM usuario WHERE cedula = ? AND id <> ?" . ($loUltimo ? ' LOCK IN SHARE MODE' : ''), [$cedula, $salvo]);
        return $otro ? self::cedulaRepetida($otro) : null;
    }

    private static function cedulaRepetida(?array $otro): array
    {
        if ($otro === null) {
            return ['status' => false, 'campo' => 'cedula', 'msg' => 'Esa cédula ya es de otro usuario.'];
        }
        $msg = 'Esa cédula ya es de ' . $otro['nombre'] . ' ' . $otro['apellido'] . '.';
        if ((int) $otro['estado'] !== 1) {
            $msg .= ' Está dado de baja: búscalo en "De baja" y reactívalo con Editar.';
        }
        return ['status' => false, 'campo' => 'cedula', 'msg' => $msg];
    }

    // La fila ya tiene justo lo que se quiere guardar (y, si se mandó una contraseña temporal, ya es esa)
    private function yaEstaAsi(array $actual, array $datos, #[\SensitiveParameter] ?string $clave): bool
    {
        $mismos = $actual['nombre'] === $datos['nombre'] && $actual['apellido'] === $datos['apellido']
            && $actual['cedula'] === $datos['cedula']
            && ($actual['celular'] === null ? null : (int) $actual['celular']) === $datos['celular']
            && (int) $actual['tipo'] === $datos['tipo'] && (int) $actual['estado'] === $datos['estado'];
        return $mismos && ($clave === null || ((int) $actual['cambiar_clave'] === 1 && password_verify($clave, $actual['password'])));
    }
}
