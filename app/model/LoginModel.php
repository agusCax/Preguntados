<?php

namespace app\model;

use app\enum\Rol;

class LoginModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function autenticar($usuario, $password)
    {
        $passwordHash = md5($password);

        // :usuario y :password son "huecos": la consulta se manda sola y los datos
        // que escribió la persona se completan aparte, así nunca se leen como SQL
        $sql = "SELECT id, nombre_usuario, estado, rol_id
                FROM usuarios
                WHERE nombre_usuario = :usuario AND password = :password";

        $userData = $this->database->queryOne($sql, [
            ':usuario' => $usuario,
            ':password' => $passwordHash
        ]);

        // Si no hay ningún usuario con esos datos, el login falla
        if ($userData === null) {
            return null;
        }

        if ((int)$userData['estado'] === 0) {
            return 'inactivo';
        }

        $rol = $this->obtenerRol((int)$userData['rol_id']);

        if($rol === null){
            return 'no autorizado';
        }

        $userData['rol'] = $rol;

        return $userData;
    }

    public function obtenerRol($rolId)
    {

        // traduce el número de rol (1, 2 o 3) a su nombre (Jugador,
        //Editor o Administrador)
        return match ($rolId) {
            Rol::Administrador->value => Rol::Administrador->name,
            Rol::Editor->value => Rol::Editor->name,
            Rol::Jugador->value => Rol::Jugador->name,
            default => null
        };
    }
}