import http from '@/api/http';

export interface DeployVariable {
    envVariable: string;
    name: string;
    description: string;
    defaultValue: string;
    rules: string;
}

export interface DeployEgg {
    id: number;
    name: string;
    description: string;
    nest: string;
    variables: DeployVariable[];
}

export interface DeployPlan {
    id: number;
    name: string;
    description: string | null;
    /** MB */
    memory: number;
    /** percent of one core */
    cpu: number;
    /** MB */
    disk: number;
    databases: number;
    backups: number;
    /** coins */
    price: number;
}

export interface DeployLocation {
    id: number;
    short: string;
    long: string | null;
    /** ids of the plans that still fit on a node here right now */
    availablePlans: number[];
}

export interface DeployOptions {
    balance: number;
    ownedServers: number;
    maxServers: number;
    plans: DeployPlan[];
    eggs: DeployEgg[];
    locations: DeployLocation[];
}

export interface DeployPayload {
    name: string;
    eggId: number;
    locationId: number;
    planId: number;
    environment?: Record<string, string>;
}

export const getDeployOptions = async (): Promise<DeployOptions> => {
    const { data } = await http.get('/api/client/deploy');

    return {
        balance: data.balance ?? 0,
        ownedServers: data.owned_servers ?? 0,
        maxServers: data.max_servers ?? 0,
        plans: (data.plans || []).map((p: any) => ({
            id: p.id,
            name: p.name,
            description: p.description ?? null,
            memory: p.memory,
            cpu: p.cpu,
            disk: p.disk,
            databases: p.databases ?? 0,
            backups: p.backups ?? 0,
            price: p.price,
        })),
        eggs: (data.eggs || []).map((e: any) => ({
            id: e.id,
            name: e.name,
            description: e.description || '',
            nest: e.nest || '',
            variables: (e.variables || []).map((v: any) => ({
                envVariable: v.env_variable,
                name: v.name,
                description: v.description || '',
                defaultValue: v.default_value ?? '',
                rules: v.rules || '',
            })),
        })),
        locations: (data.locations || []).map((l: any) => ({
            id: l.id,
            short: l.short,
            long: l.long ?? null,
            availablePlans: l.available_plans || [],
        })),
    };
};

export const deployServer = async (
    p: DeployPayload
): Promise<{ identifier: string; shortId: string; name: string; balance: number }> => {
    const { data } = await http.post('/api/client/deploy', {
        name: p.name,
        egg_id: p.eggId,
        location_id: p.locationId,
        plan_id: p.planId,
        environment: p.environment && Object.keys(p.environment).length ? p.environment : undefined,
    });

    return { identifier: data.identifier, shortId: data.short_id, name: data.name, balance: data.balance };
};
