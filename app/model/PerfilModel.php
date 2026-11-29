<?php

namespace app\model;

use Log;
use QrLib;

class PerfilModel {
    private $db;
    // Cada cuántas respuestas correctas el jugador sube de nivel
    private const PREGUNTAS_POR_NIVEL = 10;

    public function __construct($database) {
        $this->db = $database;
    }

    public function obtenerDatosUsuario($userId) {

        //ARMA TODO LO QUE SE VE EN EL PERFIL

        $usuario = $this->db->queryOne(
            "SELECT nombre_usuario, nombre_1, email, pais, ciudad, bio, latitud, longitud, foto_perfil FROM usuarios WHERE id = :id",
            [':id' => $userId]
        );

        if ($usuario === null) {
            return null;
        }

        $nombre = $usuario['nombre_1'] ?? '';
        $nombreUsuario = $usuario['nombre_usuario'] ?? '';
        $emailUsuario = $usuario['email'] ?? '';
        $paisUsuario = $usuario['pais'] ?? '';
        $ciudadUsuario = $usuario['ciudad'] ?? '';
        $bioUsuario = $usuario['bio'] ?? '';
        $latitud = $usuario['latitud'] ?? null;
        $longitud = $usuario['longitud'] ?? null;
        $fotoPerfil = $usuario['foto_perfil'] ?? '';

        $especialidad = $this->obtenerEspecialidad($userId);
        $desafiante = $this->obtenerDesafiante($userId);
        $partidas = $this->obtenerResumenPartidas($userId);
        $correctas = $this->contarRespuestasCorrectas($userId);

        return [
            'nombre' => $nombre,
            'usuario' => $nombreUsuario,
            // Letra del avatar: primera letra del nombre (o del usuario si no hay nombre)
            'inicial' => mb_strtoupper(mb_substr($nombre !== '' ? $nombre : $nombreUsuario, 0, 1)),
            'foto' => $fotoPerfil,
            'email' => $emailUsuario,
            'ubicacion' => $paisUsuario,
            'ciudad' => $ciudadUsuario,
            'latitud' => $latitud,
            'longitud' => $longitud,
            'bio' => $bioUsuario,
            'nivel' => $this->calcularNivel($correctas),
            'preguntasCorrectas' => $correctas,
            'especialidad' => $especialidad['nombre'] ?? 'Sin datos',
            'especialidadAciertos' => (int) ($especialidad['aciertos'] ?? 0),
            'especialidadIcono' => $especialidad['icono'] ?? '❓',
            'desafiante' => $desafiante['nombre'] ?? 'Sin datos',
            'desafianteAciertos' => (int) ($desafiante['aciertos'] ?? 0),
            'desafianteIcono' => $desafiante['icono'] ?? '❓',
            'partidasGanadas' => (int) ($partidas['ganadas'] ?? 0),
            'partidasPerdidas' => (int) ($partidas['perdidas'] ?? 0),
            'partidasRendidas' => (int) ($partidas['rendidas'] ?? 0),
            'logrosObtenidos' => 0,
            'totalLogros' => 47
        ];
    }

    // Aciertos del jugador por categoría, de mayor a menor % de aciertos
    private function obtenerAciertosPorCategoria($userId) {

        //(privado) PORCENTAJE DE ACIERTOS POR CATEGORÍA, SOLO EN LAS CATEGORIAS CON MÁS DE 3 O MÁS RESPUESTAS
        //ORDENA DESDE LA CATEGORIA QUE MÁS ACIERTOS TIENE LA QUE MENO TIENE, SINO, LA QUE RESPONDIÓ MAS Y SINO, POR NOMBRE

        return $this->db->queryAll(
            "SELECT c.nombre, c.icono,
                    COUNT(*) AS respondidas,
                    ROUND(SUM(pp.fue_correcta) * 100 / COUNT(*)) AS aciertos
             FROM partida_preguntas pp
             JOIN partidas pa ON pa.id = pp.partida_id
             JOIN preguntas q ON q.id = pp.pregunta_id
             JOIN categorias c ON c.id = q.categoria_id
             WHERE pa.usuario_id = :id AND pp.respondida_en IS NOT NULL
             GROUP BY c.id, c.nombre, c.icono
             HAVING COUNT(*) >= 3
             ORDER BY aciertos DESC, respondidas DESC, c.nombre ASC",
            [':id' => $userId]
        );
    }

    // La categoría donde más acierta (ITEM 0) (null si todavía no respondió nada)
    public function obtenerEspecialidad($userId) {
        $categorias = $this->obtenerAciertosPorCategoria($userId);
        return $categorias[0] ?? null;
    }

    // La categoría donde menos acierta (null si jugó menos de 2 categorías)
    public function obtenerDesafiante($userId) {
        $categorias = $this->obtenerAciertosPorCategoria($userId);

        //PIDE AL MENOS 2 CATEGORIAS PARA COMPARAR. SINO, NO TENDRÍA SENTIDO
        if (count($categorias) < 2) {
            return null;
        }

        //TOMA LA ULTIMA CATEGORIA, LA DE MENOS ACIERTOS (count($categorias) - 1)
        return $categorias[count($categorias) - 1];
    }

    // Cantidad de partidas ganadas, perdidas y rendidas del jugador
    public function obtenerResumenPartidas($userId) {
        return $this->db->queryOne(
            "SELECT SUM(resultado = 'ganada') AS ganadas,
                SUM(resultado = 'perdida') AS perdidas,
                SUM(resultado = 'rendida') AS rendidas
         FROM partidas
         WHERE usuario_id = :id",
            [':id' => $userId]
        );
    }

    // Total de respuestas correctas del jugador en todas sus partidas
    private function contarRespuestasCorrectas($userId) {
        $fila = $this->db->queryOne(
            "SELECT COALESCE(SUM(pp.fue_correcta), 0) AS correctas
             FROM partida_preguntas pp
             JOIN partidas pa ON pa.id = pp.partida_id
             WHERE pa.usuario_id = :id AND pp.respondida_en IS NOT NULL",
            [':id' => $userId]
        );

        return (int) $fila['correctas'];
    }

    // Nivel 1 al empezar, y uno más cada 10 RESPUESTAS correctas
    private function calcularNivel($correctas) {
        //EJEMPLO, 27 RESPUESTAS CORRECTAS SERÍA NIVEL 3, PORQUE EL 27 ENTRA 2 VECES EN EL 10 => 2 + 1 (POR DEFECTO) = 3
        return intdiv($correctas, self::PREGUNTAS_POR_NIVEL) + 1;
    }


    public function actualizarPerfil($userId, $datos) {

        //MODIFICO LOS DATOS DEL PERFIL

        $this->db->execute(
            "UPDATE usuarios 
                SET nombre_usuario = :nombreUsuario,
                    nombre_1 = :nombreNuevo,
                    pais = :paisNuevo,
                    ciudad = :ciudadNueva,
                    latitud = :latitud,
                    longitud = :longitud,
                    bio = :bioNuevo
                        WHERE id = :id",
            [
                ':nombreUsuario' => $datos['usuario'] ?? '',
                ':nombreNuevo' => $datos['nombre'] ?? '',
                ':paisNuevo' => $datos['ubicacion'] ?? '',
                ':ciudadNueva' => $datos['ciudad'] ?? '',
                ':latitud' => $datos['latitud'] ?? null,
                ':longitud' => $datos['longitud'] ?? null,
                ':bioNuevo' => $datos['bio'] ?? '',
                ':id' => $userId
            ]
        );

        return true;
    }

    public function guardarFotoPerfil($userId, $ruta) {
        return $this->db->execute(
            "UPDATE usuarios 
                    SET foto_perfil = :foto 
                        WHERE id = :id",
                             [':foto' => $ruta, ':id' => $userId]
                                                                    );
                                                                }

    public function obtenerRutaImagenQr($userId){

        //crea la carpeta public/qr si falta

        $qrDir = dirname(__DIR__, 2) . '/public/qr/'; //Busca ubicación donde se guardará el código QR

        //De no encontrarla, intenta crear la carpeta
        if (!is_dir($qrDir) && !mkdir($qrDir, 0755, true) && !is_dir($qrDir)) {
            Log::error("No se pudo crear la carpeta para los códigos QR.");
            return "";
        }

        // arma un enlace a perfil/showUsuario?usuario_id=TU_ID.
        $data = APP_URL . BASE_URL . '/perfil/showUsuario?usuario_id=' . $userId;
        $filename = $qrDir . 'usuario_id_' . $userId . '.png';

        // Con QrLib lo convierte en una imagen PNG y devuelve su dirección.
        QrLib::generarQr($data, $filename); 

        $urlQr = BASE_URL . '/public/qr/' . 'usuario_id_' . $userId . '.png';

        return $urlQr; 
    }
}