import VisitWorkspace, { type VisitWorkspaceProps } from './workspace';

export default function VisitReviews(props: VisitWorkspaceProps) {
    return <VisitWorkspace {...props} mode="review" />;
}

VisitReviews.layout = {
    breadcrumbs: [{ title: 'Visit review & close', href: '/visit-reviews' }],
};
