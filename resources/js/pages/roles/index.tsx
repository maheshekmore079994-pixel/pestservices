import { Form, Head, router } from '@inertiajs/react';
import {
    Archive,
    KeyRound,
    LockKeyhole,
    Pencil,
    Plus,
    ShieldCheck,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type PermissionOption = { key: string; label: string; group: string };
type Role = {
    id: string | null;
    key: string;
    name: string;
    description: string | null;
    permissions: string[];
    system: boolean;
    status: string;
    assignments: number;
};
type Props = {
    roles: Role[];
    permissionOptions: PermissionOption[];
    permissions: { manage: boolean };
};

function RoleDialog({
    role,
    permissionOptions,
    children,
}: {
    role?: Role;
    permissionOptions: PermissionOption[];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [selected, setSelected] = useState<string[]>(role?.permissions ?? []);
    const groups = permissionOptions.reduce<Record<string, PermissionOption[]>>(
        (result, permission) => {
            (result[permission.group] ??= []).push(permission);

            return result;
        },
        {},
    );
    const handleOpen = (next: boolean) => {
        setOpen(next);
        if (next) setSelected(role?.permissions ?? []);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {role ? `Edit ${role.name}` : 'Create custom role'}
                    </DialogTitle>
                    <DialogDescription>
                        Build a reusable least-privilege preset. Existing staff
                        keep their explicitly saved permissions until their
                        access is reviewed.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={role ? `/roles/${role.id}` : '/roles'}
                    method={role ? 'patch' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`role-name-${role?.id ?? 'new'}`}
                                    >
                                        Role name
                                    </Label>
                                    <Input
                                        id={`role-name-${role?.id ?? 'new'}`}
                                        name="name"
                                        required
                                        defaultValue={role?.name}
                                        placeholder="Field supervisor"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`role-description-${role?.id ?? 'new'}`}
                                    >
                                        Purpose
                                    </Label>
                                    <Input
                                        id={`role-description-${role?.id ?? 'new'}`}
                                        name="description"
                                        defaultValue={role?.description ?? ''}
                                        placeholder="What this role is responsible for"
                                    />
                                    <InputError message={errors.description} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <div className="flex flex-wrap items-end justify-between gap-2">
                                    <div>
                                        <Label>Permissions</Label>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Select only the actions required for
                                            this job function.
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge variant="secondary">
                                            {selected.length} selected
                                        </Badge>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setSelected(
                                                    permissionOptions.map(
                                                        (item) => item.key,
                                                    ),
                                                )
                                            }
                                        >
                                            Select all
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setSelected([])}
                                        >
                                            Clear
                                        </Button>
                                    </div>
                                </div>
                                <div className="grid max-h-80 gap-4 overflow-y-auto rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-3">
                                    {Object.entries(groups).map(
                                        ([group, options]) => (
                                            <fieldset
                                                key={group}
                                                className="space-y-1.5"
                                            >
                                                <legend className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    {group}
                                                </legend>
                                                {options.map((permission) => (
                                                    <label
                                                        key={permission.key}
                                                        className="flex min-h-10 cursor-pointer items-start gap-2 rounded-lg px-2 py-2 hover:bg-muted"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            name="permissions[]"
                                                            value={
                                                                permission.key
                                                            }
                                                            checked={selected.includes(
                                                                permission.key,
                                                            )}
                                                            onChange={(event) =>
                                                                setSelected(
                                                                    (current) =>
                                                                        event
                                                                            .target
                                                                            .checked
                                                                            ? [
                                                                                  ...new Set(
                                                                                      [
                                                                                          ...current,
                                                                                          permission.key,
                                                                                      ],
                                                                                  ),
                                                                              ]
                                                                            : current.filter(
                                                                                  (
                                                                                      key,
                                                                                  ) =>
                                                                                      key !==
                                                                                      permission.key,
                                                                              ),
                                                                )
                                                            }
                                                            className="mt-0.5 size-4 accent-emerald-700"
                                                        />
                                                        <span className="text-xs leading-5">
                                                            {permission.label}
                                                        </span>
                                                    </label>
                                                ))}
                                            </fieldset>
                                        ),
                                    )}
                                </div>
                                <InputError
                                    message={
                                        errors.permissions ??
                                        errors['permissions.0']
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                >
                                    {processing ? <Spinner /> : <KeyRound />}
                                    {role ? 'Save role' : 'Create role'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function RolesIndex({
    roles,
    permissionOptions,
    permissions,
}: Props) {
    const customCount = roles.filter((role) => !role.system).length;

    return (
        <>
            <Head title="Roles & permissions" />
            <div className="mx-auto flex w-full max-w-[1500px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.15em] text-emerald-700 uppercase">
                            People & access
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Roles & permissions
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Review protected system presets and create reusable
                            roles for your own operating model.
                        </p>
                    </div>
                    {permissions.manage && (
                        <RoleDialog permissionOptions={permissionOptions}>
                            <Button className="bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Create role
                            </Button>
                        </RoleDialog>
                    )}
                </section>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Card className="py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <ShieldCheck className="size-5 text-emerald-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {roles.length}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Available roles
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card className="py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <KeyRound className="size-5 text-sky-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {customCount}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Custom roles
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card className="py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <UsersRound className="size-5 text-violet-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {roles.reduce(
                                        (sum, role) => sum + role.assignments,
                                        0,
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Role assignments
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <CardTitle>Role catalogue</CardTitle>
                        <CardDescription>
                            System roles are protected. Custom roles can be
                            edited or archived when they have no assignments.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="divide-y">
                            {roles.map((role) => (
                                <div
                                    key={role.key}
                                    className="grid gap-4 p-4 lg:grid-cols-[minmax(200px,.8fr)_minmax(300px,1.4fr)_120px_100px] lg:items-start"
                                >
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-semibold">
                                                {role.name}
                                            </p>
                                            <Badge variant="outline">
                                                {role.system
                                                    ? 'System'
                                                    : 'Custom'}
                                            </Badge>
                                            {role.status !== 'active' && (
                                                <Badge variant="secondary">
                                                    {role.status}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 font-mono text-[11px] text-muted-foreground">
                                            {role.key}
                                        </p>
                                        {role.description && (
                                            <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                                {role.description}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {role.permissions.includes('*') ? (
                                            <Badge className="bg-emerald-700">
                                                All organization actions
                                            </Badge>
                                        ) : (
                                            <>
                                                {role.permissions
                                                    .slice(0, 6)
                                                    .map((key) => (
                                                        <Badge
                                                            key={key}
                                                            variant="secondary"
                                                            className="font-normal"
                                                        >
                                                            {permissionOptions.find(
                                                                (item) =>
                                                                    item.key ===
                                                                    key,
                                                            )?.label ?? key}
                                                        </Badge>
                                                    ))}
                                                {role.permissions.length >
                                                    6 && (
                                                    <Badge variant="outline">
                                                        +
                                                        {role.permissions
                                                            .length - 6}{' '}
                                                        more
                                                    </Badge>
                                                )}
                                            </>
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-lg font-semibold tabular-nums">
                                            {role.assignments}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            staff assigned
                                        </p>
                                    </div>
                                    <div className="flex justify-end gap-1">
                                        {!role.system &&
                                            permissions.manage &&
                                            role.status === 'active' && (
                                                <>
                                                    <RoleDialog
                                                        role={role}
                                                        permissionOptions={
                                                            permissionOptions
                                                        }
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            title={`Edit ${role.name}`}
                                                            aria-label={`Edit ${role.name}`}
                                                        >
                                                            <Pencil />
                                                        </Button>
                                                    </RoleDialog>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        title={`Archive ${role.name}`}
                                                        aria-label={`Archive ${role.name}`}
                                                        disabled={
                                                            role.assignments > 0
                                                        }
                                                        onClick={() => {
                                                            if (
                                                                window.confirm(
                                                                    `Archive ${role.name}? It will no longer be available for new assignments.`,
                                                                )
                                                            ) {
                                                                router.patch(
                                                                    `/roles/${role.id}/archive`,
                                                                    {},
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                            }
                                                        }}
                                                    >
                                                        <Archive />
                                                    </Button>
                                                </>
                                            )}
                                        {role.system && (
                                            <LockKeyhole className="mt-2 size-4 text-muted-foreground" />
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

RolesIndex.layout = {
    breadcrumbs: [{ title: 'Roles & permissions', href: '/roles' }],
};
