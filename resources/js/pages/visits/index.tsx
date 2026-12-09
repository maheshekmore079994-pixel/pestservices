import VisitWorkspace, { type VisitWorkspaceProps } from './workspace';

export default function VisitsIndex(props: VisitWorkspaceProps) {
    return <VisitWorkspace {...props} mode="field" />;
}

VisitsIndex.layout = {
    breadcrumbs: [{ title: 'Field visits', href: '/visits' }],
};
