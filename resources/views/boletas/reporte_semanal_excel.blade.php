<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <style>
        table { border-collapse: collapse; font-family: Calibri, Arial, sans-serif; font-size: 11pt; }
        th, td { border: 1px solid #000000; padding: 5px 8px; vertical-align: middle; white-space: nowrap; }
        .th-green { background-color: #92D050; color: #000000; font-weight: bold; text-align: center; }
        .th-yellow { background-color: #FFFF00; color: #000000; font-weight: bold; text-align: center; }
        .td-bn { background-color: #D9EAD3; }
        .money { mso-number-format: "\0022₡\0022\#\,\#\#0"; text-align: right; }
        .pct { mso-number-format: "0\.0%"; text-align: center; }
        .center { text-align: center; }
        .bold { font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <thead>
            <tr>
                <th class="th-yellow">WK</th>
                <th class="th-green">FECHA</th>
                <th class="th-green">MES ACTUAL</th>
                <th class="th-green">DESCRIPCION DEL PAGO</th>
                <th class="th-green">PROGRAMA</th>
                <th class="th-green">REGISTRO ANTIGUO</th>
                <th class="th-green">NOMBRE</th>
                <th class="th-green">BOLETA</th>
                <th class="th-green">COMPROBANTE</th>
                <th class="th-green">CUENTA DE REGISTRO</th>
                <th class="th-green">PERTENECE VIRTUAL/PRESENCIAL</th>
                <th class="th-green">INGRESO BRUTO</th>
                <th class="th-green">COMISIÓN DE DATAFONO</th>
                <th class="th-green">INGRESO NETO</th>
                <th class="th-yellow">REFERENCIA</th>
                <th class="th-yellow">CURSO / MATERIA</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $f)
                <tr>
                    <td class="center">{{ $f['wk'] }}</td>
                    <td class="center">{{ $f['fecha'] }}</td>
                    <td class="center">{{ $f['mes_actual'] }}</td>
                    <td>{{ $f['descripcion_pago'] }}</td>
                    <td>{{ $f['programa'] }}</td>
                    <td class="center">{{ $f['registro_antiguo'] }}</td>
                    <td>{{ $f['nombre'] }}</td>
                    <td class="center">{{ $f['boleta'] }}</td>
                    <td class="center">{{ $f['comprobante'] }}</td>
                    <td class="center {{ stripos($f['cuenta_registro'], 'BN') !== false ? 'td-bn' : '' }}">{{ $f['cuenta_registro'] }}</td>
                    <td class="center">{{ $f['fondo'] }}</td>
                    <td class="money">{{ round($f['ingreso_bruto']) }}</td>
                    <td class="center">{{ $f['comision_pct'] > 0 ? rtrim(rtrim(number_format($f['comision_pct'], 2), '0'), '.') . '%' : '0%' }}</td>
                    <td class="money">{{ round($f['ingreso_neto']) }}</td>
                    <td>{{ $f['referencia'] }}</td>
                    <td>{{ $f['codigos'] ? ($f['codigos'] . ' - ') : '' }}{{ $f['materias'] }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="11" class="bold" style="text-align: right; background-color: #E2EFDA;">TOTAL GENERAL:</td>
                <td class="money bold" style="background-color: #E2EFDA;">{{ round($total_bruto) }}</td>
                <td class="money bold" style="background-color: #E2EFDA;">-{{ round($total_comision) }}</td>
                <td class="money bold" style="background-color: #E2EFDA;">{{ round($total_neto) }}</td>
                <td colspan="2" style="background-color: #E2EFDA;"></td>
            </tr>
            <tr><td colspan="16" style="border: none; height: 14px;"></td></tr>
            <tr>
                <td colspan="10" style="border: none;"></td>
                <td class="th-green">RESUMEN POR FONDO</td>
                <td class="th-green">INGRESO BRUTO</td>
                <td class="th-green">COMISIÓN</td>
                <td class="th-green">INGRESO NETO</td>
                <td colspan="2" style="border: none;"></td>
            </tr>
            @foreach ($resumen_fondos as $fNombre => $fData)
                @if ($fNombre !== 'SIN ASIGNAR' || $fData['cantidad'] > 0)
                    <tr>
                        <td colspan="10" style="border: none;"></td>
                        <td class="bold">{{ $fNombre === 'DIPLOMADO' ? 'DIPLOMADOS' : $fNombre }}</td>
                        <td class="money">{{ round($fData['bruto']) }}</td>
                        <td class="money">{{ round($fData['comision']) }}</td>
                        <td class="money bold">{{ round($fData['neto']) }}</td>
                        <td colspan="2" style="border: none;"></td>
                    </tr>
                @endif
            @endforeach
            <tr><td colspan="16" style="border: none; height: 14px;"></td></tr>
            <tr>
                <td colspan="10" style="border: none;"></td>
                <td class="th-green">RESUMEN POR CUENTA</td>
                <td class="th-green">INGRESO BRUTO</td>
                <td class="th-green">COMISIÓN</td>
                <td class="th-green">INGRESO NETO</td>
                <td colspan="2" style="border: none;"></td>
            </tr>
            @foreach ($resumen_cuentas as $cNombre => $cData)
                <tr>
                    <td colspan="10" style="border: none;"></td>
                    <td class="bold {{ stripos($cNombre, 'BN') !== false ? 'td-bn' : '' }}">{{ $cNombre }}</td>
                    <td class="money">{{ round($cData['bruto']) }}</td>
                    <td class="money">{{ round($cData['comision']) }}</td>
                    <td class="money bold">{{ round($cData['neto']) }}</td>
                    <td colspan="2" style="border: none;"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
