import { AmbienteBadge } from '@/components/estado-badge';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Building2, ChartColumn, FileText, Hash, LayoutGrid, Package, ShieldCheck, Users } from 'lucide-react';
import AppLogo from './app-logo';

const principal: NavItem[] = [
    { title: 'Panel', url: '/dashboard', icon: LayoutGrid },
    { title: 'Documentos', url: '/documentos', icon: FileText },
    { title: 'Contactos', url: '/contactos', icon: Users },
    { title: 'Productos', url: '/productos', icon: Package },
    { title: 'Reportes', url: '/reportes', icon: ChartColumn },
];

const configuracion: NavItem[] = [
    { title: 'Empresa', url: '/configuracion/empresa', icon: Building2 },
    { title: 'Resoluciones', url: '/configuracion/resoluciones', icon: Hash },
    { title: 'DIAN', url: '/configuracion/dian', icon: ShieldCheck },
];

export function AppSidebar() {
    const { ambiente } = usePage<SharedData>().props;
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={principal} label="Facturación" />
                <NavMain items={configuracion} label="Configuración" />
            </SidebarContent>

            <SidebarFooter>
                <div className="px-2 group-data-[collapsible=icon]:hidden">
                    <AmbienteBadge ambiente={ambiente} />
                </div>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
