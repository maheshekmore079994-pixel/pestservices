import { Form, Head } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    KeyRound,
    MoreHorizontal,
    Plus,
    ShieldCheck,
    UserRoundCog,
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

type Branch = { id: string; code: string; name: string };
type Role = { key: string; label: string; permissions: string[] };
type PermissionOption = { key: string; label: string; group: string };
type Member = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    locale: string;
    role: string;
    roleLabel: string;
    permissions: string[];
    status: 'active' | 'inactive';
    joinedAt: string;
    isProtected: boolean;
    branches: Branch[];
};
type Props = {
    members: Member[];
    options: {
        branches: Branch[];
        roles: Role[];
        permissions: PermissionOption[];
        locales: Record<string, string>;
    };
    permissions: { manage: boolean };
};

function MemberDialog({
    member,
    options,
    children,
}: {
    member?: Member;
    options: Props['options'];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const editing = member !== undefined;
    const defaultRole = member?.role ?? 'technician';
    const permissionKeys = options.permissions.map(
        (permission) => permission.key,
    );
    const presetPermissions = (role: string) => {
        const preset =
            options.roles.find((item) => item.key === role)?.permissions ?? [];

        return preset.includes('*') ? permissionKeys : preset;
    };
    const [selectedRole, setSelectedRole] = useState(defaultRole);
    const [selectedPermissions, setSelectedPermissions] = useState<string[]>(
        member?.permissions.includes('*')
            ? permissionKeys
            : (member?.permissions ?? presetPermissions(defaultRole)),
    );
    const permissionGroups = options.permissions.reduce<
        Record<string, PermissionOption[]>
    >((groups, permission) => {
        (groups[permission.group] ??= []).push(permission);

        return groups;
    }, {});

    const handleOpenChange = (nextOpen: boolean) => {
        setOpen(nextOpen);

        if (nextOpen) {
            const nextRole = member?.role ?? 'technician';
            setSelectedRole(nextRole);
            setSelectedPermissions(
                member?.permissions.includes('*')
                    ? permissionKeys
                    : (member?.permissions ?? presetPermissions(nextRole)),
            );
        }
    };

    const togglePermission = (key: string, checked: boolean) => {
        setSelectedPermissions((current) =>
            checked
                ? Array.from(new Set([...current, key]))
                : current.filter((permission) => permission !== key),
        );
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit staff access' : 'Add staff account'}
                    </DialogTitle>
                    <DialogDescription>
                        Admin-created access only. There is no invitation or
                        public registration flow.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={editing ? `/team/${member.id}` : '/team'}
                    method={editing ? 'patch' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Name</Label>
                                    <Input
                                        name="name"
                                        required
                                        defaultValue={member?.name}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Email</Label>
                                    <Input
                                        name="email"
                                        type="email"
                                        required
                                        defaultValue={member?.email}
                                        autoComplete="email"
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label>Mobile number</Label>
                                    <Input
                                        name="phone"
                                        type="tel"
                                        inputMode="tel"
                                        placeholder="98765 43210"
                                        defaultValue={member?.phone ?? ''}
                                        autoComplete="tel"
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Technicians can sign in with this number
                                        instead of their email.
                                    </p>
                                    <InputError message={errors.phone} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Role</Label>
                                    <Select
                                        name="role"
                                        value={selectedRole}
                                        onValueChange={(role) => {
                                            setSelectedRole(role);
                                            setSelectedPermissions(
                                                presetPermissions(role),
                                            );
                                        }}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.roles.map((role) => (
                                                <SelectItem
                                                    key={role.key}
                                                    value={role.key}
                                                >
                                                    {role.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.role} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Language</Label>
                                    <Select
                                        name="locale"
                                        defaultValue={member?.locale ?? 'en'}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(
                                                options.locales,
                                            ).map(([code, label]) => (
                                                <SelectItem
                                                    key={code}
                                                    value={code}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.locale} />
                                </div>
                                {editing && (
                                    <div className="grid gap-2">
                                        <Label>Status</Label>
                                        <Select
                                            name="status"
                                            defaultValue={member.status}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="active">
                                                    Active
                                                </SelectItem>
                                                <SelectItem value="inactive">
                                                    Inactive
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.status} />
                                    </div>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <div className="flex flex-wrap items-end justify-between gap-2">
                                    <div>
                                        <Label>Action permissions</Label>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            The role loads a safe preset. Adjust
                                            individual actions when needed.
                                        </p>
                                    </div>
                                    <Badge variant="secondary">
                                        {selectedRole === 'organization_admin'
                                            ? 'Full access'
                                            : `${selectedPermissions.length} selected`}
                                    </Badge>
                                </div>
                                <div className="grid max-h-64 gap-3 overflow-y-auto rounded-xl border p-3 sm:grid-cols-2">
                                    {Object.entries(permissionGroups).map(
                                        ([group, groupPermissions]) => (
                                            <fieldset
                                                key={group}
                                                className="space-y-1.5"
                                            >
                                                <legend className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                                    {group}
                                                </legend>
                                                {groupPermissions.map(
                                                    (permission) => (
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
                                                                checked={selectedPermissions.includes(
                                                                    permission.key,
                                                                )}
                                                                disabled={
                                                                    selectedRole ===
                                                                    'organization_admin'
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    togglePermission(
                                                                        permission.key,
                                                                        event
                                                                            .target
                                                                            .checked,
                                                                    )
                                                                }
                                                                className="mt-0.5 size-4 accent-emerald-700"
                                                            />
                                                            {selectedRole ===
                                                                'organization_admin' && (
                                                                <input
                                                                    type="hidden"
                                                                    name="permissions[]"
                                                                    value={
                                                                        permission.key
                                                                    }
                                                                />
                                                            )}
                                                            <span className="text-xs leading-5">
                                                                {
                                                                    permission.label
                                                                }
                                                            </span>
                                                        </label>
                                                    ),
                                                )}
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
                            <div className="grid gap-2">
                                <Label>Branch access</Label>
                                <div className="grid gap-2 rounded-xl border p-3 sm:grid-cols-2">
                                    {options.branches.map((branch) => (
                                        <label
                                            key={branch.id}
                                            className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg px-2 hover:bg-muted"
                                        >
                                            <input
                                                type="checkbox"
                                                name="branch_ids[]"
                                                value={branch.id}
                                                defaultChecked={
                                                    !editing ||
                                                    member.branches.some(
                                                        (item) =>
                                                            item.id ===
                                                            branch.id,
                                                    )
                                                }
                                                className="size-4 accent-emerald-700"
                                            />
                                            <span className="min-w-0">
                                                <span className="block text-sm font-medium">
                                                    {branch.name}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {branch.code}
                                                </span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                <InputError
                                    message={
                                        errors.branch_ids ??
                                        errors['branch_ids.0']
                                    }
                                />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>
                                        {editing
                                            ? 'New password (optional)'
                                            : 'Temporary password'}
                                    </Label>
                                    <Input
                                        name="password"
                                        type="password"
                                        required={!editing}
                                        autoComplete="new-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Confirm password</Label>
                                    <Input
                                        name="password_confirmation"
                                        type="password"
                                        required={!editing}
                                        autoComplete="new-password"
                                    />
                                </div>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                >
                                    {processing ? <Spinner /> : <KeyRound />}
                                    {editing ? 'Save access' : 'Create account'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function TeamIndex({ members, options, permissions }: Props) {
    const activeCount = members.filter(
        (member) => member.status === 'active',
    ).length;
    const branchCoverage = new Set(
        members.flatMap((member) => member.branches.map((branch) => branch.id)),
    ).size;

    return (
        <>
            <Head title="Team & access" />
            <div className="space-y-5 p-4 md:p-6">
                <div className="flex flex-col gap-4 rounded-2xl border bg-card p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.18em] text-emerald-700 uppercase">
                            Administration
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Team & access
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Create staff directly and control their role and
                            branch scope.
                        </p>
                    </div>
                    {permissions.manage && (
                        <MemberDialog options={options}>
                            <Button className="bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Add staff
                            </Button>
                        </MemberDialog>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Card className="gap-2 py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <UsersRound className="size-5 text-emerald-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {members.length}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Total staff
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card className="gap-2 py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <CheckCircle2 className="size-5 text-emerald-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {activeCount}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Active accounts
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card className="gap-2 py-4 shadow-none">
                        <CardContent className="flex items-center gap-3 px-4">
                            <Building2 className="size-5 text-emerald-700" />
                            <div>
                                <p className="text-xl font-semibold">
                                    {branchCoverage}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Branches covered
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.45fr)_minmax(320px,.65fr)]">
                    <Card className="gap-0 py-0 shadow-none">
                        <CardHeader className="border-b py-4">
                            <CardTitle>Staff directory</CardTitle>
                            <CardDescription>
                                Access is denied server-side when a membership
                                is inactive.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="divide-y">
                                {members.map((member) => (
                                    <div
                                        key={member.id}
                                        className="grid gap-3 p-4 sm:grid-cols-[minmax(190px,1fr)_160px_minmax(170px,1fr)_44px] sm:items-center"
                                    >
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <p className="truncate text-sm font-semibold">
                                                    {member.name}
                                                </p>
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        member.status ===
                                                        'active'
                                                            ? 'border-emerald-200 text-emerald-700'
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    {member.status}
                                                </Badge>
                                            </div>
                                            <p className="truncate text-xs text-muted-foreground">
                                                {member.email}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-sm font-medium">
                                                {member.roleLabel}
                                            </p>
                                            <p className="text-xs text-muted-foreground uppercase">
                                                {member.locale}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {member.branches.map((branch) => (
                                                <Badge
                                                    key={branch.id}
                                                    variant="secondary"
                                                >
                                                    {branch.code}
                                                </Badge>
                                            ))}
                                        </div>
                                        {permissions.manage &&
                                        !member.isProtected ? (
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Manage ${member.name}`}
                                                    >
                                                        <MoreHorizontal />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <MemberDialog
                                                        member={member}
                                                        options={options}
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            Edit access
                                                        </DropdownMenuItem>
                                                    </MemberDialog>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        ) : (
                                            <ShieldCheck className="size-4 text-muted-foreground" />
                                        )}
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card id="roles" className="scroll-mt-6 shadow-none">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <UserRoundCog className="size-5 text-emerald-700" />
                                Role presets
                            </CardTitle>
                            <CardDescription>
                                Deny-by-default permissions enforced by Laravel.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {options.roles.map((role) => (
                                <div
                                    key={role.key}
                                    className="rounded-xl border p-3"
                                >
                                    <p className="text-sm font-semibold">
                                        {role.label}
                                    </p>
                                    <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                        {role.permissions[0] === '*'
                                            ? 'All organization actions'
                                            : `${role.permissions.length} allowed actions`}
                                    </p>
                                    {role.permissions[0] !== '*' && (
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            {role.permissions
                                                .slice(0, 4)
                                                .map((permissionKey) => (
                                                    <Badge
                                                        key={permissionKey}
                                                        variant="secondary"
                                                        className="font-normal"
                                                    >
                                                        {options.permissions.find(
                                                            (permission) =>
                                                                permission.key ===
                                                                permissionKey,
                                                        )?.label ??
                                                            permissionKey}
                                                    </Badge>
                                                ))}
                                            {role.permissions.length > 4 && (
                                                <Badge
                                                    variant="outline"
                                                    className="font-normal"
                                                >
                                                    +
                                                    {role.permissions.length -
                                                        4}{' '}
                                                    more
                                                </Badge>
                                            )}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

TeamIndex.layout = {
    breadcrumbs: [{ title: 'Team & access', href: '/team' }],
};
