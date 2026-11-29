<?php

namespace app\controller;

use Request;

class InicioController
{
    private $model;
    private $render;

    public function __construct($model, $render)
    {
        $this->model = $model;
        $this->render = $render;
    }

    public function show()
    {
        $usuario = $_SESSION['usuario'] ?? null;

        // Sin sesión: pantalla de bienvenida
        if (!isset($usuario)) {
            $this->render->renderiza("bienvenida", [], false);
            return;
        }

        // Los editores y administradores no llegan acá: AccessControl los manda a su panel.
        // Acá solo queda el jugador, que ve el podio (los 3 mejores)
        $data['nombre_usuario'] = $usuario;

        $top = $this->model->getTopUsuarios();
        $data['hayPodio'] = !empty($top);
        $data['podio'] = $this->armarPodio($top);
        $this->render->renderiza("inicio", $data);
    }

    private function armarPodio($top)
    {
        $podio = [];

        //PREPARA SIEMPRE TRES LUGARES EN EL FOR
        for ($i = 0; $i < 3; $i++) {
            if (isset($top[$i])) {
                //SI HAY LUGAR, GUARDA EL JUGADOR
                $podio[] = [
                    'posicion' => $i + 1,
                    'hayJugador' => true,
                    'nombre' => $top[$i]['nombre_usuario'],
                    'puntaje' => $top[$i]['puntaje_total']
                ];
            } else {
                //SINO, LO DEVUELVE VACÍO
                $podio[] = ['posicion' => $i + 1, 'hayJugador' => false];
            }
        }

        return $podio;
    }
}