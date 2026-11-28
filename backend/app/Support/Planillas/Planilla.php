<?php

namespace App\Support\Planillas;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Una hoja de Excel con columnas fijas: genera la plantilla vacía para
 * llenar, exporta los registros con esas mismas columnas (así el archivo
 * exportado se puede corregir y volver a subir) y lee lo que el colegio sube.
 *
 * Cada columna es ['clave', 'titulo', 'ancho', 'requerida', 'ayuda'] y,
 * opcionalmente, 'texto' (no dejar que Excel la convierta en número: DNI,
 * códigos), 'fecha' o 'lista' (valores del desplegable).
 *
 * @template TModelo of \Illuminate\Database\Eloquent\Model
 */
abstract class Planilla
{
    /** Filas que se preparan con formato y desplegables en la plantilla. */
    private const FILAS_CON_FORMATO = 1000;

    /** Tope de filas por archivo: más que eso, mejor en varias partes. */
    public const MAXIMO_DE_FILAS = 2000;

    /** Cuántos desplegables lleva el libro que se está armando. */
    private int $desplegables = 0;

    /** @return list<array{clave: string, titulo: string, ancho: int, requerida: bool, ayuda: string, texto?: bool, fecha?: bool, lista?: list<string>}> */
    abstract protected function columnas(): array;

    /** Nombre de la hoja y del archivo: "Alumnos", "Personal". */
    abstract protected function titulo(): string;

    /** @return list<string> Texto de la hoja "Instrucciones". */
    abstract protected function instrucciones(): array;

    // ── Escribir ─────────────────────────────────────────────────────────────

    /** La plantilla vacía, con encabezados, ayudas y desplegables. */
    public function plantilla(): Spreadsheet
    {
        return $this->libro([]);
    }

    /**
     * @param  iterable<array<string, string|null>>  $filas  por clave de columna
     * @param  list<string>  $extras  columnas solo informativas al final (no se importan)
     */
    protected function libro(iterable $filas, array $extras = []): Spreadsheet
    {
        $this->desplegables = 0;
        $libro = new Spreadsheet;
        $libro->getProperties()->setTitle($this->titulo())->setCreator(config('app.name'));

        $hoja = $libro->getActiveSheet();
        $hoja->setTitle($this->titulo());
        $columnas = $this->columnas();
        $ultimaFila = self::FILAS_CON_FORMATO + 1;

        foreach ($columnas as $i => $columna) {
            $letra = Coordinate::stringFromColumnIndex($i + 1);
            $hoja->setCellValueExplicit("{$letra}1", $columna['titulo'].($columna['requerida'] ? ' *' : ''), DataType::TYPE_STRING);
            $hoja->getColumnDimension($letra)->setWidth($columna['ancho']);
            $hoja->getComment("{$letra}1")->getText()->createTextRun($columna['ayuda']);
            $rango = "{$letra}2:{$letra}{$ultimaFila}";

            if ($columna['texto'] ?? false) {
                $hoja->getStyle($rango)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            if ($columna['fecha'] ?? false) {
                $hoja->getStyle($rango)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }

            if (isset($columna['lista'])) {
                $this->desplegable($libro, $hoja, $rango, $columna);
            }
        }

        foreach ($extras as $j => $extra) {
            $letra = Coordinate::stringFromColumnIndex(count($columnas) + $j + 1);
            $hoja->setCellValueExplicit("{$letra}1", $extra, DataType::TYPE_STRING);
            $hoja->getColumnDimension($letra)->setWidth(14);
        }

        $ultima = Coordinate::stringFromColumnIndex(count($columnas) + count($extras));
        $encabezado = $hoja->getStyle("A1:{$ultima}1");
        $encabezado->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $encabezado->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1F4E79');
        $hoja->freezePane('A2');

        // Todo se escribe como texto: un nombre que empieza con "=" no se vuelve fórmula.
        $fila = 2;
        foreach ($filas as $registro) {
            foreach ([...array_column($columnas, 'clave'), ...$extras] as $i => $clave) {
                $valor = $registro[$clave] ?? null;

                if ($valor !== null && $valor !== '') {
                    $hoja->setCellValueExplicit([$i + 1, $fila], (string) $valor, DataType::TYPE_STRING);
                }
            }
            $fila++;
        }

        $this->hojaDeInstrucciones($libro);
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** @param  array{titulo: string, lista?: list<string>}  $columna */
    private function desplegable(Spreadsheet $libro, Worksheet $hoja, string $rango, array $columna): void
    {
        // Los valores van en una hoja oculta, una columna por desplegable.
        $listas = $libro->getSheetByName('Listas');
        if ($listas === null) {
            $listas = $libro->createSheet()->setTitle('Listas');
            $listas->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        }
        $col = Coordinate::stringFromColumnIndex(++$this->desplegables);

        $valores = $columna['lista'] ?? [];
        foreach ($valores as $i => $valor) {
            $listas->setCellValueExplicit($col.($i + 1), $valor, DataType::TYPE_STRING);
        }

        $validacion = new DataValidation;
        $validacion->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle($columna['titulo'])
            ->setError('Elige un valor de la lista.')
            ->setFormula1('Listas!$'.$col.'$1:$'.$col.'$'.max(1, count($valores)));
        $hoja->setDataValidation($rango, $validacion);
    }

    private function hojaDeInstrucciones(Spreadsheet $libro): void
    {
        $hoja = $libro->createSheet(1)->setTitle('Instrucciones');
        $hoja->getColumnDimension('A')->setWidth(110);
        $hoja->setCellValueExplicit('A1', "Cómo llenar la hoja «{$this->titulo()}»", DataType::TYPE_STRING);
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $fila = 3;
        foreach ($this->instrucciones() as $linea) {
            $hoja->setCellValueExplicit("A{$fila}", $linea, DataType::TYPE_STRING);
            $hoja->getStyle("A{$fila}")->getAlignment()->setWrapText(true);
            $fila++;
        }

        $fila++;
        $hoja->setCellValueExplicit("A{$fila}", 'Columnas:', DataType::TYPE_STRING);
        $hoja->getStyle("A{$fila}")->getFont()->setBold(true);

        foreach ($this->columnas() as $columna) {
            $fila++;
            $hoja->setCellValueExplicit("A{$fila}", '• '.$columna['titulo'].($columna['requerida'] ? ' (obligatoria)' : '').': '.$columna['ayuda'], DataType::TYPE_STRING);
            $hoja->getStyle("A{$fila}")->getAlignment()->setWrapText(true);
        }
    }

    public function descargar(Spreadsheet $libro, string $nombre): StreamedResponse
    {
        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, $nombre, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    // ── Importar ─────────────────────────────────────────────────────────────

    /** Cuántos errores se muestran como máximo; el resto se resume. */
    private const ERRORES_A_MOSTRAR = 30;

    /**
     * Registros ya guardados con esos códigos, por código en minúsculas.
     *
     * @param  list<string>  $codigos
     * @return array<string, TModelo>
     */
    abstract protected function existentes(array $codigos): array;

    /**
     * Convierte una fila del archivo en los datos que se validan. Las celdas
     * vacías no se incluyen: así no borran lo que ya estaba guardado.
     *
     * @param  array<string, string|null>  $fila
     * @param  TModelo|null  $existente
     * @return array{0: array<string, mixed>, 1: list<string>} datos y problemas
     */
    abstract protected function preparar(array $fila, $existente): array;

    /**
     * @param  TModelo|null  $existente
     * @return array<string, mixed>
     */
    abstract protected function reglas($existente): array;

    /**
     * Las reglas para una fila. Si el registro ya existe, una celda vacía
     * conserva lo guardado: lo obligatorio solo se valida si viene en la fila.
     *
     * @param  TModelo|null  $existente
     * @return array<string, mixed>
     */
    private function reglasDeLaFila($existente): array
    {
        $reglas = $this->reglas($existente);

        if ($existente === null) {
            return $reglas;
        }

        return array_map(
            fn ($regla) => is_array($regla) ? array_map(fn ($parte) => $parte === 'required' ? 'sometimes' : $parte, $regla) : $regla,
            $reglas,
        );
    }

    /** @return array<string, string> */
    abstract protected function mensajes(): array;

    /**
     * @param  array<string, mixed>  $datos  ya validados
     * @param  TModelo|null  $existente
     */
    abstract protected function guardar(array $datos, $existente): void;

    /**
     * Valida todo el archivo y, solo si no hay ningún error, guarda todas las
     * filas: o entra el archivo completo o no entra nada. Un código que ya
     * existe actualiza ese registro; uno nuevo lo crea.
     *
     * @return array{creados: int, actualizados: int}
     */
    public function importar(UploadedFile $archivo): array
    {
        $filas = $this->leer($archivo);
        $existentes = $this->existentes(array_values(array_filter(array_column($filas, 'codigo'))));

        $errores = [];
        $listos = [];
        $vistos = ['codigo' => [], 'correo' => []];

        foreach ($filas as $numero => $fila) {
            $existente = $existentes[Str::lower($fila['codigo'] ?? '')] ?? null;
            [$datos, $problemas] = $this->preparar($fila, $existente);

            // El código de alguien que ya existe no cambia (es lo que lleva el QR
            // del carné), aunque en el archivo se haya escrito en minúsculas.
            if ($existente !== null) {
                $datos['codigo'] = $existente->getAttribute('codigo');
            }

            // Que el mismo código o correo no aparezca dos veces en el archivo.
            foreach (['codigo' => 'El código', 'correo' => 'El correo'] as $campo => $nombre) {
                $valor = Str::lower((string) ($datos[$campo] ?? ''));

                if ($valor === '') {
                    continue;
                }

                if (isset($vistos[$campo][$valor])) {
                    $problemas[] = "{$nombre} {$datos[$campo]} ya está en la fila {$vistos[$campo][$valor]}.";
                } else {
                    $vistos[$campo][$valor] = $numero;
                }
            }

            $validador = Validator::make($datos, $this->reglasDeLaFila($existente), $this->mensajes());
            $problemas = [...$problemas, ...$validador->errors()->all()];

            if ($problemas !== []) {
                $errores[] = "Fila {$numero}: ".implode(' ', array_unique($problemas));
            } else {
                $listos[] = [$validador->validated(), $existente];
            }
        }

        if ($errores !== []) {
            $total = count($errores);
            $mostrar = array_slice($errores, 0, self::ERRORES_A_MOSTRAR);

            if ($total > self::ERRORES_A_MOSTRAR) {
                $mostrar[] = 'Y '.($total - self::ERRORES_A_MOSTRAR).' filas más con errores.';
            }

            $this->rechazar(["No se importó nada: corrige {$total} ".($total === 1 ? 'fila' : 'filas').' y vuelve a subir el archivo.', ...$mostrar]);
        }

        return DB::transaction(function () use ($listos) {
            $resultado = ['creados' => 0, 'actualizados' => 0];

            foreach ($listos as [$datos, $existente]) {
                $this->guardar($datos, $existente);
                $resultado[$existente === null ? 'creados' : 'actualizados']++;
            }

            return $resultado;
        });
    }

    // ── Leer ─────────────────────────────────────────────────────────────────

    /**
     * Las filas con datos del archivo subido, por número de fila de Excel y
     * por clave de columna. Las columnas se reconocen por su título, así que
     * el orden no importa y las columnas extra se ignoran.
     *
     * @return array<int, array<string, string|null>>
     */
    protected function leer(UploadedFile $archivo): array
    {
        $tipo = match (strtolower($archivo->getClientOriginalExtension())) {
            'xls' => 'Xls',
            'csv' => 'Csv',
            default => 'Xlsx',
        };

        try {
            $lector = IOFactory::createReader($tipo);
            $lector->setReadDataOnly(true);
            $libro = $lector->load($archivo->getRealPath());
        } catch (Throwable) {
            $this->rechazar(['No se pudo leer el archivo. Guárdalo como Excel (.xlsx) y vuelve a subirlo.']);
        }

        $hoja = $libro->getSheetByName($this->titulo()) ?? $libro->getSheet(0);
        $alto = $hoja->getHighestDataRow();
        $ancho = $hoja->getHighestDataColumn();
        $celdas = $hoja->rangeToArray("A1:{$ancho}{$alto}", null, false, false, false);
        $libro->disconnectWorksheets();

        $posiciones = $this->ubicarColumnas(array_shift($celdas) ?? []);
        $filas = [];

        foreach ($celdas as $i => $celda) {
            $fila = [];
            foreach ($this->columnas() as $columna) {
                $posicion = $posiciones[$columna['clave']] ?? null;
                $fila[$columna['clave']] = $posicion === null ? null : $this->valor($celda[$posicion] ?? null, $columna);
            }

            if (array_filter($fila, fn ($v) => $v !== null) !== []) {
                $filas[$i + 2] = $fila;
            }
        }

        if ($filas === []) {
            $this->rechazar(['El archivo no tiene filas con datos.']);
        }

        if (count($filas) > self::MAXIMO_DE_FILAS) {
            $this->rechazar(['El archivo tiene '.count($filas).' filas; súbelo en partes de hasta '.self::MAXIMO_DE_FILAS.'.']);
        }

        return $filas;
    }

    /**
     * @param  list<mixed>  $encabezados
     * @return array<string, int>
     */
    private function ubicarColumnas(array $encabezados): array
    {
        $porTitulo = [];
        foreach ($encabezados as $posicion => $texto) {
            $porTitulo[self::normalizar((string) $texto)] = $posicion;
        }

        $posiciones = [];
        $faltan = [];
        foreach ($this->columnas() as $columna) {
            $posicion = $porTitulo[self::normalizar($columna['titulo'])] ?? null;

            if ($posicion !== null) {
                $posiciones[$columna['clave']] = $posicion;
            } elseif ($columna['requerida']) {
                $faltan[] = $columna['titulo'];
            }
        }

        if ($faltan !== []) {
            $this->rechazar(['Al archivo le falta la columna: '.implode(', ', $faltan).'. Usa la plantilla que se descarga aquí mismo.']);
        }

        return $posiciones;
    }

    /** @param  array{fecha?: bool}  $columna */
    private function valor(mixed $valor, array $columna): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (($columna['fecha'] ?? false) && is_numeric($valor)) {
            return FechaExcel::excelToDateTimeObject((float) $valor)->format('Y-m-d');
        }

        // Un DNI escrito en una celda numérica llega como 71115662.0.
        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (string) (int) $valor;
        }

        $texto = trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? '');

        if ($texto === '') {
            return null;
        }

        if ($columna['fecha'] ?? false) {
            return self::fecha($texto) ?? $texto;
        }

        return $texto;
    }

    /** "15/03/2012", "15-03-2012" o "2012-03-15" a "2012-03-15"; null si no se entiende. */
    private static function fecha(string $texto): ?string
    {
        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $texto, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $texto, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        return null;
    }

    /** Para comparar sin mayúsculas, tildes, espacios de más ni el asterisco de obligatoria. */
    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace('*', '', Str::lower(Str::ascii($texto)))) ?? '');
    }

    /** @param  list<string>  $errores */
    protected function rechazar(array $errores): never
    {
        throw ValidationException::withMessages(['archivo' => $errores]);
    }
}
