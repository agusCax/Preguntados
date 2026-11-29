<?php

namespace app\controller;

use Redirect;
use app\enum\Rol;
use app\enum\MotivoReporte;
use app\enum\ResultadoPartida;

class PreguntaController
{
    private $render;
    private $preguntaModel;
    private const MAX_PREGUNTAS_POR_PARTIDA = 50;
    private const PREGUNTAS_POR_ETAPA = 10;

    private const SEGUNDOS_POR_PREGUNTA = 30;

    // Cuántas respuestas correctas hacen falta para ganar el bono
    private const CORRECTAS_PARA_BONO = 5;

    private const MAX_DESCRIPCION_REPORTE = 500;

    public function __construct($preguntaModel, $render)
    {
        $this->preguntaModel = $preguntaModel;
        $this->render = $render;
    }

    public function show()
    {
        // Si no hay partida en curso, se crea una en la base y se guarda su id (INT). Contadores en cero
        if (!isset($_SESSION['partida_activa'])) {
            unset($_SESSION['partida_finalizada']);
            $_SESSION['partida_activa'] = $this->preguntaModel->crearPartida($_SESSION['usuario_id']);
            $_SESSION['puntaje'] = 0;
            $_SESSION['contadorCorrectas'] = 0;
            $_SESSION['correctasPartida'] = 0;
        }

        // Sonido pendiente de la respuesta anterior (se usa una sola vez, así F5 no lo repite)
        $sonido = $_SESSION['sonido'] ?? '';
        unset($_SESSION['sonido']);

        // Efecto (animación) pendiente de la respuesta anterior, también se usa una sola vez
        $efecto = $_SESSION['efecto'] ?? null;
        unset($_SESSION['efecto']);

        $idPartida = $_SESSION['partida_activa'];


        // Al completar cada etapa se ofrece retirarse o seguir (CHECKPOINT) (antes de entregar otra pregunta)
        if (!empty($_SESSION['checkpoint'])) {
            $this->mostrarEtapa();
        }
        $preguntasRespondidas = $this->preguntaModel->obtenerPreguntasRespondidas($idPartida);

        //Le pide una pregunta al modelo
        $pregunta = $this->preguntaModel->obtenerPreguntaParaPartida($idPartida);

        //Si no quedan, gana la partida.
        if (!$pregunta) {
            if (!$pregunta) {
                // No quedan preguntas: se cierra la partida con el puntaje actual
                $this->terminarPartida(
                    '¡Ganaste la partida!',
                    'Respondiste todas las preguntas disponibles.',
                    'ganada'
                );
            }
        }

        //Si la pregunta es nueva, anota la hora de inicio en la sesión (si recargás la página, el tiempo no se reinicia).
        if (($_SESSION['pregunta_actual'] ?? null) != $pregunta['id']) {
            $_SESSION['pregunta_actual'] = $pregunta['id'];
            $_SESSION['inicio_pregunta'] = time(); //HORA (ES UN NÚMERO GRANDE)
        }

        $segundos_usados = time() - $_SESSION['inicio_pregunta'];
        $segundos_restantes = max(0, self::SEGUNDOS_POR_PREGUNTA - $segundos_usados);

        // Si el tiempo ya se agotó (ej: recargó la página tarde), se termina la partida
        if ($segundos_restantes <= 0) {
            $this->preguntaModel->registrarTiempoAgotado($idPartida, $pregunta['id']);
            $this->terminarPartida(
                'Se acabó el tiempo',
                'La partida terminó porque se agotó el tiempo.',
                'tiempo'
            );
        }

        //Arma las opciones con letras A, B, C, D
        $letras = ['A', 'B', 'C', 'D'];
        $respuestasFormateadas = [];
        foreach ($pregunta['opciones'] as $index => $opcion) {
            $respuestasFormateadas[] = [
                'id'    => $opcion['id'],
                'letra' => $letras[$index] ?? '',
                'texto' => $opcion['texto']
            ];
        }

        // Racha de respuestas correctas hacia el bono (para la barra de la pantalla)
        $racha = $_SESSION['contadorCorrectas'] ?? 0;

        // y muestra la pantalla con todos los datos (puntaje, tiempo, racha...)
        $datos = [
            'pantalla_pregunta'   => true,
            'categoria_color'    => $pregunta['color'] ?? '#0284c7',
            'categoria_icono'    => $pregunta['icono'] ?? '❓',
            'categoria_nombre'   => $pregunta['categoria'] ?? 'General',
            'puntaje'            => $_SESSION['puntaje'] ?? 0,
            'segundos_totales'   => self::SEGUNDOS_POR_PREGUNTA,
            'segundos_restantes' => $segundos_restantes,
            'pregunta_id'        => $pregunta['id'],
            'pregunta_texto'     => $pregunta['texto'],
            'respuestas'         => $respuestasFormateadas,
            'sonido'             => $sonido,
            'efecto'             => $efecto,
            'racha'              => $racha,
            'racha_total'        => self::CORRECTAS_PARA_BONO,
            'racha_porcentaje'   => $racha * 100 / self::CORRECTAS_PARA_BONO
        ];

        $this->render->renderiza("pregunta", $datos, false);
    }

    public function responder()
    {
        //se ejecuta cuando elegís una opción.

        //NO HAY PARTIDA, LOGIN
        if (!isset($_SESSION['partida_activa'])) {
            Redirect::to(BASE_URL . '/login/show');
            exit();
        }

        $idPartida = $_SESSION['partida_activa'];
        $idPregunta = $_POST['pregunta_id'] ?? null;
        $idRespuesta = $_POST['respuesta_id'] ?? null;
        $tiempoAgotado = ($_POST['tiempo_agotado'] ?? '0') === '1';
        $segundosUsados = time() - ($_SESSION['inicio_pregunta'] ?? time());
        $tiempoAgotado = $tiempoAgotado || $segundosUsados > self::SEGUNDOS_POR_PREGUNTA;

        if (!$idPregunta) {
            Redirect::to(BASE_URL . '/pregunta/show');
            exit();
        }

        //Valida el tiempo en el servidor: si pasaron más de 30 segundos o no elegiste nada, registra tiempo agotado y termina.
        if ($tiempoAgotado || !$idRespuesta) {
            $this->preguntaModel->registrarTiempoAgotado($idPartida, $idPregunta);
            $this->terminarPartida(
                'Se acabó el tiempo',
                'La partida terminó porque se agotó el tiempo.',
                'tiempo'
            );
        }

        //Le pide al modelo que registre la respuesta y diga si es correcta.
        $esCorrecta = $this->preguntaModel->registrarRespuesta($idPartida, $idPregunta, $idRespuesta);

        if ($esCorrecta) {
            $_SESSION['puntaje'] = ($_SESSION['puntaje'] ?? 0) + 1;
            $_SESSION['sonido'] = 'correcta';
            $_SESSION['efecto'] = ['clase' => 'correcta', 'texto' => '+1'];
            $_SESSION['contadorCorrectas'] = ($_SESSION['contadorCorrectas'] ?? 0) + 1; //CONTADOR

            //BONO
            if ($_SESSION['contadorCorrectas'] === self::CORRECTAS_PARA_BONO) {
                $_SESSION['puntaje'] += 5;
                $_SESSION['contadorCorrectas'] = 0; //REINICIA
                $_SESSION['efecto'] = ['clase' => 'bono', 'texto' => '+6 ¡Bono!'];
            }
            $_SESSION['correctasPartida'] = ($_SESSION['correctasPartida'] ?? 0) + 1;

            //SI SUPERA EL MAXIMO DE PREGUNTAS X PARTIDA, GANA
            if ($_SESSION['correctasPartida'] >= self::MAX_PREGUNTAS_POR_PARTIDA) {
                $this->terminarPartida(
                    '¡Ganaste la partida!',
                    'Respondiste ' . self::MAX_PREGUNTAS_POR_PARTIDA . ' preguntas correctamente.',
                    'ganada'
                );
            }

            // Si llega a un múltiplo de 10, activa el checkpoint (etapa)
            if ($_SESSION['correctasPartida'] % self::PREGUNTAS_POR_ETAPA === 0) {
                $_SESSION['checkpoint'] = true;
            }
            Redirect::to(BASE_URL . '/pregunta/show');
        } else {

            //SINO, PIERDE PUNTOS DE PENALIZACION, SIN BAJAR DE 0
            $penalizacion = $this->penalizacionIncorrectas($idPregunta);
            $_SESSION['puntaje'] = max(0, ($_SESSION['puntaje'] ?? 0) - $penalizacion);

            // Mensaje que explica por qué se perdieron puntos
            $dificultad = $this->preguntaModel->obtenerDificultadPregunta($idPregunta);
            $nombresDificultad = ['Facil' => 'fácil', 'Regular' => 'regular', 'Dificil' => 'difícil'];
            $mensajePenalizacion = 'Respondiste mal una pregunta ' . $nombresDificultad[$dificultad]
                . ', por eso la penalización fue de ' . $penalizacion
                . ($penalizacion === 1 ? ' punto.' : ' puntos.');

            $this->terminarPartida(
                'Respuesta incorrecta',
                'La partida terminó porque la respuesta no era correcta.',
                'perdida',
                $mensajePenalizacion
            );
        }
        exit();
    }

    // Cuántos puntos resta fallar una pregunta, según su dificultad
    private function penalizacionIncorrectas($idPregunta)
    {
        $dificultad = $this->preguntaModel->obtenerDificultadPregunta($idPregunta);

        return match ($dificultad) {
            'Facil'   => 3,
            'Regular' => 2,
            'Dificil' => 1,
        };
    }


    private function terminarPartida($titulo, $mensaje, $tipoResultado, $mensajePenalizacion = '')
    {
        // cierra la partida. Guarda el puntaje y el resultado

        $puntaje = $_SESSION['puntaje'] ?? 0;
        $correctas = $_SESSION['correctasPartida'] ?? 0;
        $idPartidaTerminada = $_SESSION['partida_activa'] ?? null;

        if (isset($_SESSION['partida_activa'])) {
            $resultado = match ($tipoResultado) {
                'ganada' => ResultadoPartida::Ganada,
                'rendida' => ResultadoPartida::Rendida,
                default => ResultadoPartida::Perdida,   // respuesta incorrecta o tiempo agotado
            };

            $this->preguntaModel->terminarPartida($_SESSION['partida_activa'], $puntaje, $resultado->value);
        }

        //limpia las variables de la partida de la sesión
        unset($_SESSION['partida_activa'], $_SESSION['puntaje'], $_SESSION['pregunta_actual'], $_SESSION['inicio_pregunta'], $_SESSION['contadorCorrectas'], $_SESSION['correctasPartida'], $_SESSION['checkpoint'], $_SESSION['sonido'], $_SESSION['efecto']);

        $sonido = ($tipoResultado === 'ganada') ? 'correcta' : 'incorrecta';

        // Se guarda la partida terminada para poder reportar sus preguntas desde la pantalla de resultado
        $preguntasPartida = [];
        $preguntaFinal = null;

        //SI HAY PARTIDA TERMINADA, OBTIENE SUS PREGUNTAS
        if ($idPartidaTerminada !== null) {
            $_SESSION['partida_finalizada'] = $idPartidaTerminada;
            $preguntas = $this->preguntaModel->obtenerPreguntasDePartida($idPartidaTerminada);

            foreach ($preguntas as $indice => $pregunta) {
                $preguntasPartida[] = [
                    'numero'               => $indice + 1,
                    'id'                   => $pregunta['id'],
                    'texto'                => $pregunta['texto'],
                    'respuesta_correcta'   => $pregunta['respuesta_correcta'],
                    'puede_reportar'       => $pregunta['estado'] === 'activa',
                    'etiqueta_no_reportar' => $pregunta['estado'] === 'reportada' ? 'Reportada' : 'No disponible',
                ];

                // La última pregunta sin acertar es la que terminó la partida
                if ($pregunta['fue_correcta'] === null || (int) $pregunta['fue_correcta'] === 0) {
                    $preguntaFinal = $pregunta;
                }
            }
        }

        //SI NO GANÓ LA PARTIDA Y HAY PREGUNTA FINAL, SE MUESTRAN  RESULTADOS PARA REPORTAR
        $mostrarRespuesta = $tipoResultado !== 'ganada' && $preguntaFinal !== null;

        $this->render->renderiza('resultado', [
            'sonido' => $sonido,
            'pantalla_resultado' => true,
            'resultado_titulo' => $titulo,
            'resultado_mensaje' => $mensaje,
            'resultado_tipo' => ($tipoResultado === 'rendida') ? 'perdida' : $tipoResultado,
            'puntaje' => $puntaje,
            'penalizacion_mensaje' => $mensajePenalizacion,
            'gano' => $tipoResultado === 'ganada',
            'correctas' => $correctas,
            'pregunta_final' => $mostrarRespuesta ? $preguntaFinal['texto'] : null,
            'respuesta_correcta_final' => $mostrarRespuesta ? $preguntaFinal['respuesta_correcta'] : null,
            'hay_preguntas' => !empty($preguntasPartida),
            'preguntas_partida' => $preguntasPartida,
            'motivos_reporte' => array_map(fn($motivo) => $motivo->value, MotivoReporte::cases()),
        ], false);

        exit();
    }
// Pantalla de etapa completada: retirarse (ganar) o seguir jugando
    private function mostrarEtapa()
    {
        //la pantalla que aparece cada 10 correctas:
        $this->render->renderiza('resultado', [
            'pantalla_resultado' => true,
            'resultado_tipo' => 'ganada',
            'etapa' => true,
            'resultado_titulo' => '¡Completaste ' . $_SESSION['correctasPartida'] . ' preguntas!',
            'resultado_mensaje' => 'Podés retirarte ahora y ganar la partida, o seguir por más puntos. Si respondés mal, perdés.',
            'puntaje' => $_SESSION['puntaje'] ?? 0
        ], false);

        exit();
    }

// Solo se puede retirar quien está en una etapa completada
    public function retirarse()
    {
        //SOLO FUNCIONA CON POST Y EN UNA ETAPA COMPLETADA
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['partida_activa']) || empty($_SESSION['checkpoint'])) {
            Redirect::to(BASE_URL . '/pregunta/show');
        }

        $this->terminarPartida(
            '¡Ganaste la partida!',
            'Te retiraste con ' . $_SESSION['correctasPartida'] . ' preguntas correctas.',
            'ganada'
        );
    }

    public function seguir()
    {
        //BORRA EL CHECKPOINT CON EL UNSET
        unset($_SESSION['checkpoint']);
        Redirect::to(BASE_URL . '/pregunta/show');
    }

    // Rendirse deja la partida en 0 puntos, sin importar cuántos tenía
    public function rendirse()
    {
        //NECESITO MÉTODO POST Y UNA PARTIDA ACTIVA
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['partida_activa'])) {
            Redirect::to(BASE_URL . '/inicio/show');
        }

        //ELIMINA EL PUNTAJE Y TERMINA LA PARTIDA
        $_SESSION['puntaje'] = 0;

        $this->terminarPartida(
            'Te rendiste',
            'La partida terminó con 0 puntos.',
            'rendida'
        );
    }
    public function reportar()
    {

        //  lo usa la pantalla de resultado y responde en formato JSON

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->responderJson(405, false, 'Método no permitido.');
        }

        // Solo se reportan preguntas de la última partida terminada
        $idPartida = $_SESSION['partida_finalizada'] ?? null;
        $idPregunta = $_POST['pregunta_id'] ?? null;

        if ($idPartida === null) {
            $this->responderJson(409, false, 'No hay una partida terminada para reportar.');
        }

        if (!is_string($idPregunta) || !ctype_digit($idPregunta)) {
            $this->responderJson(400, false, 'Datos invalidos.');
        }

        if (!$this->preguntaModel->preguntaFueMostradaAlUsuario($idPartida, (int) $idPregunta, $_SESSION['usuario_id'])) {
            $this->responderJson(403, false, 'Esa pregunta no se mostró en tu partida.');
        }

        //EL MOTIVO DEBE SER VÁLIDO
        $motivo = $_POST['motivo'] ?? null;
        $descripcion = $_POST['descripcion'] ?? '';

        if (!is_string($motivo) || !is_string($descripcion)) {
            $this->responderJson(400, false, 'Datos invalidos.');
        }

        $motivo = trim($motivo);
        $descripcion = trim($descripcion);

        $motivoReporte = MotivoReporte::tryFrom($motivo);

        if ($motivoReporte === null) {
            $this->responderJson(400, false, 'Elegí un motivo valido.');
        }

        //LA DESCRIPCION NO DEBE SUPERAR EL MÁXIMO DE CARACTERES
        if (mb_strlen($descripcion, 'UTF-8') > self::MAX_DESCRIPCION_REPORTE) {
            $this->responderJson(400, false, 'La descripción no puede superar los ' . self::MAX_DESCRIPCION_REPORTE . ' caracteres.');
        }

        if ($descripcion === '') {
            $descripcion = null;
        }

        //Después le pide al modelo que registre el reporte
        $reportado = $this->preguntaModel->registrarReporte((int) $idPregunta, $_SESSION['usuario_id'], $motivoReporte->value, $descripcion);

        //SI EXISTE UN REPORTE, ERROR 409
        if (!$reportado) {
            $this->responderJson(409, false, 'Esta pregunta ya fue reportada.');
        }

        //REPORTE EXITOSO, CÓDIGO 200
        $this->responderJson(200, true, 'El reporte fue enviado.');
    }

    private function responderJson($codigo, $exito, $mensaje)
    {
        http_response_code($codigo);
        header('Content-Type: application/json');
        echo json_encode(['exito' => $exito, 'mensaje' => $mensaje]);
        exit();
    }
    
    public function agregar()
    {
        $categorias = $this->preguntaModel->obtenerCategoriasActivas();

        //si entrás por GET, muestra el formulario para proponer una pregunta
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->render->renderiza("agregarPregunta", ['categorias' => $categorias]);
            return;
        }

        $pregunta = trim((string) ($_POST['pregunta_texto'] ?? ''));
        $respuestaCorrecta = $_POST['respuesta_correcta'] ?? null;
        $categoriaId = $_POST['categoria_id'] ?? null;
        $respuestasPost = is_array($_POST['respuestas'] ?? null) ? $_POST['respuestas'] : [];

        $respuestas = [];
        for ($i = 0; $i < 4; $i++) {
            $texto = $respuestasPost[$i]['texto'] ?? '';
            $respuestas[] = is_string($texto) ? trim($texto) : '';
        }

        $this->validarPropuesta($pregunta, $respuestas, $respuestaCorrecta, $categoriaId, $categorias);

        $this->preguntaModel->registrarPropuesta($_SESSION['usuario_id'], (int) $categoriaId, $pregunta, $respuestas, $respuestaCorrecta);
        $this->confirmarRegistroPropuesta();
    }

    private function validarPropuesta($pregunta, $respuestas, $respuestaCorrecta, $categoriaId, $categorias)
    {
        $idsValidos = array_map('intval', array_column($categorias, 'id'));

        $esValida = $pregunta !== '' && mb_strlen($pregunta) <= 500
            && count($respuestas) === 4
            && !in_array('', $respuestas, true)
            && max(array_map('mb_strlen', $respuestas)) <= 255
            && in_array($respuestaCorrecta, ['0', '1', '2', '3'], true)
            && in_array((int) $categoriaId, $idsValidos, true);

        if (!$esValida) {
            $this->render->renderiza("agregarPregunta", [
                'categorias' => $categorias,
                'error' => 'Completá todos los campos y elegí una categoría válida.',
                'pregunta' => $pregunta,
            ]);
            exit();
        }
    }

    private function confirmarRegistroPropuesta()
    {
        //Muestra la confirmacion y los botones de seguir
        $datos = [
            'confirmacion_titulo' => '¡Gracias por registrar tu pregunta!',
            'confirmacion_mensaje' => 'Pronto recibirás noticias sobre tu propuesta.',
            'url_boton_principal' => BASE_URL . '/pregunta/agregar',
            'url_boton_secundario' => BASE_URL . '/inicio/show',
            'confirmacion_boton_principal' => 'Proponer otra pregunta',
            'confirmacion_boton_secundario' => 'Volver al inicio',
        ];

        $this->render->renderiza("confirmacionAgregarPregunta", $datos, true);
    }
}
