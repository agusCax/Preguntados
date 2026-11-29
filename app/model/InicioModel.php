<?php

namespace app\model;
class InicioModel
{
    private $database;

    public function __construct($database)
    {
        $this->database = $database;
    }

    public function getTopUsuarios() {

        //trae los 3 mejores puntajes (MAX)
        // descarta los de 0 puntos y, si empatan, gana el que se registró primero (ID)

        $sql =
            "SELECT u.nombre_usuario, MAX(p.puntaje) AS puntaje_total
        FROM usuarios u
        INNER JOIN partidas p ON p.usuario_id = u.id AND p.estado = 'terminada'
        GROUP BY u.id, u.nombre_usuario
        HAVING puntaje_total > 0
        ORDER BY puntaje_total DESC, u.id ASC
        LIMIT 3";

        return $this->database->queryAll($sql);
    }
}