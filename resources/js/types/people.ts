/** Props of the People page (app/Http/Controllers/People/EmployeeController.php). */

export type Person = {
    id: number;
    firstName: string;
    lastName: string | null;
    name: string;
    email: string | null;
    phone: string | null;
    position: string;
    colour: string;
    employmentType: string;
    employmentLabel: string;
    hourlyRate: number | null;
    maxHours: number | null;
    branchIds: number[];
    branches: string[];
    /** active: has a login; invited: a link is waiting; none: not invited yet */
    account: 'active' | 'invited' | 'none';
    archived: boolean;
};

export type PeoplePageProps = {
    people: {
        data: Person[];
        total: number;
        currentPage: number;
        lastPage: number;
        previous: string | null;
        next: string | null;
    };
    filters: { search: string; status: 'active' | 'archived' };
    branches: { id: number; name: string }[];
    employmentTypes: { value: string; label: string }[];
    currency: string;
};

/**
 * Colours a person can be given on the roster. They are data (stored per
 * person, shown as a ring around their initials), so they live here, not in tokens.
 */
export const PERSON_COLOURS = [
    '#2639e0',
    '#5b3df5',
    '#c9281c',
    '#ff8f6b',
    '#ffc53d',
    '#1f8a5b',
    '#0e7490',
    '#62646e',
];
