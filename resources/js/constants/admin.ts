export interface StatusTabOption {
    label: string;
    value: string;
}

export interface AdminTableHeader {
    label: string;
    align?: 'left' | 'center' | 'right';
}

export const CLASSROOM_STATUS_TABS: StatusTabOption[] = [
    { label: '全部', value: 'all' },
    { label: '啟用', value: 'enabled' },
    { label: '停用', value: 'disabled' },
];
