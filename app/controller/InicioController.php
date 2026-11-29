<?php

namespace app\controller;

use app\enum\Rol;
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

        //DECIDE QUÉ MOSTRAR SEGÚN QUIEN SOS


        $usuario = $_SESSION['usuario'] ?? null;
        $rol = $_SESSION['rol'] ?? null;

        if(! isset($usuario)){
            $this->render->renderiza("bienvenida", [], false);
        }

        switch ($rol) {
            case Rol::Jugador->name: //SI SOS JUGADOR, MUESTRA EL PODIO (3 MEJORES)
                $data['nombre_usuario'] = $usuario;
    
                $top = $this->model->getTopUsuarios();
                $data['hayPodio'] = !empty($top);
                $data['podio'] = $this->armarPodio($top);
                $this->render->renderiza("inicio", $data);
                break;
    
            case Rol::Editor->name: //SI SOS EDITOR TE REDIRIGE AL EDITOR SHOW
                header('Location: ' . BASE_URL . '/editor/show');
                break;
    
            case Rol::Administrador->name: // SI SOS ADMINISTRADOR TE REDIRIGE AL ADMINISTRADOR SHOW
                header('Location: ' . BASE_URL . '/administrador/show');
                break;
        }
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