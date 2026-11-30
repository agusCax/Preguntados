<?php

namespace app\model;
use app\enum\EstadoPregunta;

class PreguntaModel
{
    private $database;

    // ----- Reglas del juego (lógica de negocio) -----
    public const MAX_PREGUNTAS_POR_PARTIDA = 50;
    public const PREGUNTAS_POR_ETAPA = 10;

    public const SEGUNDOS_POR_PREGUNTA = 30;

    // Cuántas respuestas correctas hacen falta para ganar el bono
    public const CORRECTAS_PARA_BONO = 5;

    public function __construct($database)
    {
        $this->database = $database;
    }


    public function crearPartida($idUsuario)
    {
        // Si quedó una partida abandonada, se cierra como rendida con 0 puntos
        $this->database->execute(
            "UPDATE partidas
            SET estado = 'terminada', resultado = 'rendida', puntaje = 0, fecha_fin = NOW()
            WHERE usuario_id = :usuario_id AND estado = 'en_curso'",
            [':usuario_id' => $idUsuario]
        );

        $this->database->execute(
            "INSERT INTO partidas (usuario_id) VALUES (:usuario_id)",
            [':usuario_id' => $idUsuario]
        );

        // DEVUELVE EL ID DE LA PARTIDA
        return (int)$this->database->lastInsertId();
    }

    public function terminarPartida($idPartida, $puntaje, $resultado)
    {
        $this->database->execute(
            "UPDATE partidas
            SET estado = 'terminada', puntaje = :puntaje, resultado = :resultado, fecha_fin = NOW()
            WHERE id = :id",
            // Guarda puntaje, resultado y fecha de fin.
            [':puntaje' => $puntaje, ':resultado' => $resultado, ':id' => $idPartida]
        );
    }


    // Si ya hay una pregunta entregada y sin responder en la partida (ej: F5), la devuelve.
    // Si no, sortea una nueva que no se haya usado en la partida y la registra.
    public function obtenerPreguntaParaPartida($idPartida)
    {
        $pendiente = $this->database->queryOne(
            "SELECT pregunta_id FROM partida_preguntas
            WHERE partida_id = :partida_id AND respondida_en IS NULL
            LIMIT 1",
            [':partida_id' => $idPartida]
        );

        if ($pendiente) {
            $idPregunta = $pendiente['pregunta_id'];

        } else {
            $idUsuario = $this->obtenerIdUsuarioDePartida($idPartida);

            // 1) SINO, busca las preguntas que el usuario nunca vio, en ninguna partida
            $candidatas = $this->database->queryAll(
                "SELECT p.id
                FROM preguntas p
                JOIN categorias c ON c.id = p.categoria_id
                WHERE p.estado = 'activa'
                AND c.activa = 1
                AND p.id NOT IN (
                    SELECT pp.pregunta_id
                    FROM partida_preguntas pp
                    JOIN partidas pa ON pa.id = pp.partida_id
                    WHERE pa.usuario_id = :usuario_id
                )
                ORDER BY RAND()",
                [':usuario_id' => $idUsuario]
            );

            // 2) Si ya las vio todas, se permiten repetidas (menos las de esta partida)
            if (!$candidatas) {
                $candidatas = $this->database->queryAll(
                    "SELECT p.id
                    FROM preguntas p
                    JOIN categorias c ON c.id = p.categoria_id
                    WHERE p.estado = 'activa'
                    AND c.activa = 1
                    AND p.id NOT IN (
                        SELECT pregunta_id FROM partida_preguntas WHERE partida_id = :partida_id
                    )
                    ORDER BY RAND()",
                    [':partida_id' => $idPartida]
                );
            }

            if (!$candidatas) {
                return null; // no quedan preguntas, devuelve null
            }

            // SINO, ELIGE LA PREGUNTA SEGÚN EL NIVEL DEL JUGADOR
            $idPregunta = $this->elegirPreguntaSegunNivel($candidatas, $idUsuario);

            // LO ANOTA EN PARTIDA_PREGUNTAS
            $this->database->execute(
                "INSERT INTO partida_preguntas (partida_id, pregunta_id) VALUES (:partida_id, :pregunta_id)",
                [':partida_id' => $idPartida, ':pregunta_id' => $idPregunta]
            );
        }

        // PREPARA LA PREGUNTA A DEVOLVER: TEXTO, NOMBRE, CATEGORIA, COLOR E ICONO
        $pregunta = $this->database->queryOne(
            "SELECT p.id, p.texto, c.nombre AS categoria, c.color, c.icono
            FROM preguntas p
            JOIN categorias c ON c.id = p.categoria_id
            WHERE p.id = :id",
            [':id' => $idPregunta]
        );

        $pregunta['opciones'] = $this->database->queryAll(
            "SELECT id, texto FROM respuestas WHERE pregunta_id = :id ORDER BY RAND()",
            [':id' => $idPregunta]
        );

        // DEVUELVE LA PREGUNTA
        return $pregunta;
    }

    // Devuelve true/false si la respuesta es correcta. Guarda el resultado en partida_preguntas.
    public function registrarRespuesta($idPartida, $idPregunta, $idRespuesta)
    {
        $opcion = $this->database->queryOne(
            "SELECT es_correcta FROM respuestas WHERE id = :id AND pregunta_id = :pregunta_id",
            [':id' => $idRespuesta, ':pregunta_id' => $idPregunta]
        );

        // VERIFICA SI ES CORRECTA, TRUE O FALSE
        $esCorrecta = $opcion ? (bool)$opcion['es_correcta'] : false;

        $this->database->execute(
            "UPDATE partida_preguntas
            SET respuesta_id = :respuesta_id, fue_correcta = :correcta, respondida_en = NOW()
            WHERE partida_id = :partida_id AND pregunta_id = :pregunta_id",
            [
                ':respuesta_id' => $opcion ? $idRespuesta : null,
                ':correcta'     => $esCorrecta ? 1 : 0,
                ':partida_id'   => $idPartida,
                ':pregunta_id'  => $idPregunta,
            ]
        );

        return $esCorrecta;
    }

    // Tiempo agotado: queda respondida sin respuesta y como incorrecta.
    public function registrarTiempoAgotado($idPartida, $idPregunta)
    {
        $this->database->execute(
            "UPDATE partida_preguntas
            SET fue_correcta = 0, respondida_en = NOW()
            WHERE partida_id = :partida_id AND pregunta_id = :pregunta_id",
            [':partida_id' => $idPartida, ':pregunta_id' => $idPregunta]
        );
    }

    public function obtenerPreguntasRespondidas($idPartida)
    {
        return $this->database->queryAll(
            "SELECT pregunta_id, respuesta_id, fue_correcta, respondida_en
            FROM partida_preguntas
            WHERE partida_id = :partida_id AND respondida_en IS NOT NULL",
            [':partida_id' => $idPartida]
        );
    }


    // Porcentaje de veces que se respondió bien la pregunta (50 si es nueva y nadie la respondió)
    public function obtenerPorcentajePreguntaCorrecta($idPregunta)
    {
        $sql = $this->database->queryOne(
            "SELECT COUNT(*) AS total_intentos, SUM(pp.fue_correcta) AS total_correctas
            FROM partida_preguntas pp
            WHERE pregunta_id = :pregunta_id AND respondida_en IS NOT NULL",
            [':pregunta_id' => $idPregunta]
        );

        $totalIntentos = (int)$sql['total_intentos'];
        $totalCorrectas = (int)$sql['total_correctas'];

        if ($totalIntentos === 0) {
            return 50.00; // si la pregunta sorteada tiene 0 intentos (es nueva), queda dificultad Regular
        }

        return round(($totalCorrectas / $totalIntentos) * 100, 2);
    }

    // Clasifica la pregunta: Facil (>= 70%), Dificil (<= 30%) o Regular
    public function obtenerDificultadPregunta($idPregunta)
    {
        $porcentaje = $this->obtenerPorcentajePreguntaCorrecta($idPregunta);

        return match (true) {
            $porcentaje >= 70.00 => 'Facil',
            $porcentaje <= 30.00 => 'Dificil',
            default              => 'Regular',
        };
    }


    private function obtenerIdUsuarioDePartida($idPartida)
    {
        $fila = $this->database->queryOne(
            "SELECT usuario_id FROM partidas WHERE id = :id",
            [':id' => $idPartida]
        );

        return (int)$fila['usuario_id'];
    }

    // % de aciertos del jugador en todo su historial (50 si es nuevo)
    public function obtenerNivelDelJugador($idUsuario)
    {
        $datos = $this->database->queryOne(
            "SELECT COUNT(*) AS total, SUM(pp.fue_correcta) AS correctas
            FROM partida_preguntas pp
            JOIN partidas pa ON pa.id = pp.partida_id
            WHERE pa.usuario_id = :usuario_id AND pp.respondida_en IS NOT NULL",
            [':usuario_id' => $idUsuario]
        );

        $total = (int)$datos['total'];

        if ($total === 0) {
            return 50.00; // jugador nuevo: nivel regular
        }

        return round(((int)$datos['correctas'] / $total) * 100, 2);
    }

    // Jugador que acierta mucho (usa el método anterior para esto) recibe preguntas difíciles;
    // el que acierta poco recibe fáciles.
    private function elegirPreguntaSegunNivel($candidatas, $idUsuario)
    {
        $nivel = $this->obtenerNivelDelJugador($idUsuario); // método anterior = nivel

        $dificultadBuscada = match (true) {
            $nivel >= 70.00 => 'Dificil',
            $nivel <= 30.00 => 'Facil',
            default         => 'Regular',
        };

        foreach ($candidatas as $candidata) {
            if ($this->obtenerDificultadPregunta($candidata['id']) === $dificultadBuscada) {
                return $candidata['id'];
            }
        }

        return $candidatas[0]['id']; // si no hay de ese nivel, cualquiera
    }

    // Preguntas que se mostraron en una partida (en orden), con su respuesta correcta
    public function obtenerPreguntasDePartida($idPartida)
    {
        return $this->database->queryAll(
            "SELECT p.id, p.texto, p.estado, pp.fue_correcta,
                    (SELECT r.texto FROM respuestas r
                     WHERE r.pregunta_id = p.id AND r.es_correcta = 1
                     LIMIT 1) AS respuesta_correcta
            FROM partida_preguntas pp
            JOIN preguntas p ON p.id = pp.pregunta_id
            WHERE pp.partida_id = :partida_id
            ORDER BY pp.id",
            [':partida_id' => $idPartida]
        );
    }

    // Sirve para que nadie reporte una pregunta que no vio en su partida
    public function preguntaFueMostradaAlUsuario($idPartida, $idPregunta, $idUsuario)
    {
        $fila = $this->database->queryOne(
            "SELECT pp.id
            FROM partida_preguntas pp
            JOIN partidas pa ON pa.id = pp.partida_id
            WHERE pp.partida_id = :partida_id
            AND pp.pregunta_id = :pregunta_id
            AND pa.usuario_id = :usuario_id",
            [':partida_id' => $idPartida, ':pregunta_id' => $idPregunta, ':usuario_id' => $idUsuario]
        );

        return $fila !== null && $fila !== false;
    }

    public function registrarReporte($idPregunta, $idUsuario, $motivo, $descripcion = null)
    {
        // Cambia la pregunta de "activa" a "reportada" y guarda el reporte.
        $preguntasModificadas = $this->database->execute(
            "UPDATE preguntas p
            SET p.estado = :estadoNuevo
            WHERE p.id = :id AND p.estado = :estadoActual",
            [
                ':estadoNuevo'  => EstadoPregunta::Reportada->value,
                ':estadoActual' => EstadoPregunta::Activa->value,
                ':id'           => $idPregunta
            ]
        );

        // Si la pregunta no estaba activa es 0
        if ($preguntasModificadas !== 1) {
            return false;
        }

        $reporteInsertado = false;

        try {
            $reporteInsertado = $this->database->execute(
                "INSERT INTO reportes (pregunta_id, usuario_id, motivo, descripcion) VALUES (:idPregunta, :idUsuario, :motivo, :descripcion)",
                [
                    ':idPregunta'  => $idPregunta,
                    ':idUsuario'   => $idUsuario,
                    ':motivo'      => $motivo,
                    ':descripcion' => $descripcion
                ]
            );
        } catch (\PDOException $e) {
            $reporteInsertado = false;
        }

        // Si el insert falló (excepción o 0 filas), se revierte el estado de la pregunta
        if ($reporteInsertado !== 1) {
            $this->database->execute(
                "UPDATE preguntas p
                SET p.estado = :estadoNuevo
                WHERE p.id = :id",
                [
                    ':estadoNuevo' => EstadoPregunta::Activa->value,
                    ':id'          => $idPregunta
                ]
            );
            return false;
        }

        return true;
    }

    // Obtiene todas las categorías activas para el selector de sugerir pregunta
    public function obtenerCategoriasActivas()
    {
        return $this->database->queryAll(
            "SELECT id, nombre, icono FROM categorias WHERE activa = 1 ORDER BY id"
        );
    }

    public function registrarPropuesta($idUsuario, $categoriaId, $pregunta, $respuestas, $respuestaCorrecta)
    {
        // INSERTA LA PREGUNTA COMO "PENDIENTE"
        $this->database->execute(
            "INSERT INTO preguntas (categoria_id, texto, estado) VALUES (:categoria_id, :texto, :estado)",
            [
                ':categoria_id' => (int) $categoriaId,
                ':texto'        => $pregunta,
                ':estado'       => EstadoPregunta::Pendiente->value
            ]
        );

        $idPregunta = (int) $this->database->lastInsertId();

        // TAMBIEN INSERTA SUS 4 RESPUESTAS Y MARCA LA CORRECTA
        foreach (array_values($respuestas) as $indice => $respuesta) {
            $this->database->execute(
                "INSERT INTO respuestas (pregunta_id, texto, es_correcta) VALUES (:pregunta_id, :texto, :es_correcta)",
                [
                    ':pregunta_id' => $idPregunta,
                    ':texto'       => $respuesta,
                    ':es_correcta' => $indice === (int) $respuestaCorrecta ? 1 : 0
                ]
            );
        }

        // SE APRUEBA EN EL EDITOR
        return $idPregunta;
    }

    // ----- REGLAS DEL JUEGO: el controlador solo guarda el resultado en la sesión -----

    // Segundos que le quedan al jugador para responder (nunca baja de 0)
    public function calcularSegundosRestantes($inicioPregunta)
    {
        $segundosUsados = time() - $inicioPregunta;

        return max(0, self::SEGUNDOS_POR_PREGUNTA - $segundosUsados);
    }

    // true si el jugador tardó más de 30 segundos en responder
    public function seAgotoElTiempo($inicioPregunta)
    {
        $segundosUsados = time() - $inicioPregunta;

        return $segundosUsados > self::SEGUNDOS_POR_PREGUNTA;
    }

    // Acierto: suma 1 punto, y cada 5 correctas seguidas suma 5 más (bono).
    // Devuelve los valores nuevos y tres avisos: si hubo bono, si ganó la partida y si completó una etapa.
    public function calcularAcierto($puntaje, $contadorCorrectas, $correctasPartida)
    {
        $puntaje = $puntaje + 1;
        $contadorCorrectas = $contadorCorrectas + 1; //CONTADOR

        //BONO
        $hayBono = $contadorCorrectas === self::CORRECTAS_PARA_BONO;
        if ($hayBono) {
            $puntaje = $puntaje + 5;
            $contadorCorrectas = 0; //REINICIA
        }

        $correctasPartida = $correctasPartida + 1;

        return [
            'puntaje'           => $puntaje,
            'contadorCorrectas' => $contadorCorrectas,
            'correctasPartida'  => $correctasPartida,
            'hayBono'           => $hayBono,
            //SI SUPERA EL MAXIMO DE PREGUNTAS X PARTIDA, GANA
            'ganoPartida'       => $correctasPartida >= self::MAX_PREGUNTAS_POR_PARTIDA,
            // Si llega a un múltiplo de 10, completa una etapa (checkpoint)
            'llegoAEtapa'       => $correctasPartida % self::PREGUNTAS_POR_ETAPA === 0,
        ];
    }

    // Cuántos puntos resta fallar una pregunta, según su dificultad
    public function penalizacionIncorrectas($idPregunta)
    {
        $dificultad = $this->obtenerDificultadPregunta($idPregunta);

        return match ($dificultad) {
            'Facil'   => 3,
            'Regular' => 2,
            'Dificil' => 1,
        };
    }

    // Resta la penalización al puntaje, sin bajar de 0
    public function restarPenalizacion($puntaje, $penalizacion)
    {
        return max(0, $puntaje - $penalizacion);
    }
}
