<?php

namespace App\Enums;

enum Permiso: string
{
    case Dashboard = 'dashboard';
    case SubPrestamos = 'prestamos';
    case Recibos = 'recibos';
    case PagosRecibos = 'pagos';
    case Anulaciones = 'anulaciones';
    case ReportePosicionDeuda = 'reportes.posicion-deuda';
    case ReporteFlujoEfectivo = 'reportes.flujo-efectivo';
    case ReporteEstadoCuenta = 'reportes.estado-cuenta';
    case ReporteAlertasVencimiento = 'reportes.alertas-vencimiento';
    case ReporteCicloConversion = 'reportes.ciclo-conversion-efectivo';
    case Lineas = 'lineas';
    case Empresas = 'empresas';
    case Bancos = 'bancos';
    case TiposTasa = 'tipos-tasa';
    case TiposPago = 'tipos-pago';
    case Administracion = 'administracion';

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Dashboard',
            self::SubPrestamos => 'Sub Préstamo (crear, editar y revisiones)',
            self::Recibos => 'Recibos (consulta)',
            self::PagosRecibos => 'Pagos de recibos (registrar pagos)',
            self::Anulaciones => 'Anulaciones',
            self::ReportePosicionDeuda => 'Posición consolidada de deuda',
            self::ReporteFlujoEfectivo => 'Flujo de efectivo proyectado (13 semanas)',
            self::ReporteEstadoCuenta => 'Estado de cuenta',
            self::ReporteAlertasVencimiento => 'Alertas de vencimiento',
            self::ReporteCicloConversion => 'Ciclo de conversión de efectivo',
            self::Lineas => 'Líneas de crédito',
            self::Empresas => 'Empresas',
            self::Bancos => 'Bancos',
            self::TiposTasa => 'Tipos de tasa',
            self::TiposPago => 'Tipos de pago',
            self::Administracion => 'Roles y permisos (usuarios y accesos)',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Dashboard => 'General',
            self::SubPrestamos, self::Recibos, self::PagosRecibos, self::Anulaciones => 'Operaciones',
            self::ReportePosicionDeuda, self::ReporteFlujoEfectivo, self::ReporteEstadoCuenta, self::ReporteAlertasVencimiento, self::ReporteCicloConversion => 'Reportes',
            self::Lineas, self::Empresas, self::Bancos, self::TiposTasa, self::TiposPago => 'Configuración',
            self::Administracion => 'Administración',
        };
    }

    public function isReport(): bool
    {
        return $this->group() === 'Reportes';
    }

    /**
     * Permiso de un reporte a partir de su slug, o null si no existe.
     */
    public static function forReport(string $slug): ?self
    {
        $permission = self::tryFrom('reportes.'.$slug);

        return $permission?->isReport() ? $permission : null;
    }

    /**
     * Pantalla a la que lleva la opción de menú del permiso.
     */
    public function url(): string
    {
        return match ($this) {
            self::Dashboard => route('dashboard'),
            self::SubPrestamos => route('prestamos.index'),
            self::Recibos => route('recibos.index'),
            self::PagosRecibos => route('recibos.pagos'),
            self::Anulaciones => route('anulaciones.index'),
            self::ReportePosicionDeuda, self::ReporteFlujoEfectivo, self::ReporteEstadoCuenta, self::ReporteAlertasVencimiento, self::ReporteCicloConversion => route('reportes.show', substr($this->value, strlen('reportes.'))),
            self::Lineas => route('lineas.index'),
            self::Empresas => route('empresas.index'),
            self::Bancos => route('bancos.index'),
            self::TiposTasa => route('tipos-tasa.index'),
            self::TiposPago => route('tipos-pago.index'),
            self::Administracion => route('roles.index'),
        };
    }

    /**
     * Permisos agrupados por sección del menú, en el orden del menú.
     *
     * @return array<string, array<int, self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = $permission;
        }

        return $groups;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
