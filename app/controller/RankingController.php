<?php

namespace app\controller;

use Redirect;

class RankingController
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
        $usuarioId = $_SESSION['usuario_id'] ?? null;

        //pide al modelo el ranking de todos y las partidas del usuario logueado

        $jugadores = $this->model->getRanking();
        $partidas = $this->model->getPartidasDeUsuario($usuarioId);

        //arma los datos con los dos métodos de abajo y muestra la pantalla.

        $data = $this->armarRanking($jugadores, $usuarioId);
        $data += $this->armarMisPartidas($partidas);

        $this->render->renderiza("ranking", $data);
    }

    // Numera a los jugadores (1°, 2°, 3°...) y marca cuál es el usuario que está mirando
    private function armarRanking($jugadores, $usuarioId)
    {
        $ranking = [];
        $miPosicion = null;
        $miTotal = 0;

        //recorre la lista y a cada jugador le agrega su posición (1°, 2°, 3°...)

        foreach ($jugadores as $i => $jugador) {
            $posicion = $i + 1;
            $puntaje = (int)$jugador['puntaje_maximo'];
            $soyYo = (int)$jugador['id'] === (int)$usuarioId;

            //EL USUARIO QUE ESTÁ MIRANDO
            if ($soyYo) {
                $miPosicion = $posicion;
                $miTotal = $puntaje;
            }

            $ranking[] = [
                'posicion' => $posicion,
                'id' => $jugador['id'],
                'nombre' => $jugador['nombre_usuario'],
                'cantidad_partidas' => (int)$jugador['cantidad_partidas'],
                'puntaje' => $puntaje,
                // Solo los 3 primeros con puntos llevan una medalla
                'medalla' => ($puntaje > 0 && $posicion <= 3) ? $posicion : false,
                'esYo' => $soyYo
            ];
        }

        return [
            'ranking' => $ranking,
            'hayRanking' => !empty($ranking),
            'miPosicion' => $miPosicion,
            'miTotal' => $miTotal
        ];
    }

    // / Lista las partidas del usuario con su número, puntaje y un pequeño resumen.
    private function armarMisPartidas($partidas)
    {
        $misPartidas = [];
        $total = count($partidas);
        $mejor = 0;
        $terminadas = 0;

        // arma la lista de tus partidas
        foreach ($partidas as $partida) {
            $terminada = $partida['estado'] === 'terminada';
            $puntaje = (int)$partida['puntaje'];

            //cantidad y tu mejor puntaje.
            if ($terminada) {
                $terminadas++;
                $mejor = max($mejor, $puntaje);
            }

            // El número es cuántas partidas del usuario tienen un id menor o igual
            $numero = 0;
            foreach ($partidas as $otra) {
                if ($otra['id'] <= $partida['id']) {
                    $numero++;
                }
            }

            //(número, fecha, puntaje)
            $misPartidas[] = [
                'numero' => $numero,
                'fecha' => date('d/m/Y H:i', strtotime($partida['fecha_inicio'])),
                'puntaje' => $puntaje,
                'terminada' => $terminada
            ];
        }

        return [
            'misPartidas' => $misPartidas,
            'hayMisPartidas' => !empty($misPartidas),
            'misPartidasTerminadas' => $terminadas,
            'miMejorPartida' => $mejor
        ];
    }
}
