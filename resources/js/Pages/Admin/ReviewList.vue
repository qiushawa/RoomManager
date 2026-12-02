<template>
    <Head title="審核列表 | Admin" />
    <AdminLayout title="審核列表">
        <BookingWorkspace
            list-route="/admin/reviews"
            :bookings="bookings"
            :filters="filters"
            :buildings="buildings"
            :periods="periods"
            :tabs="WORKSPACE_STATUS_TABS.pendingOnly"
            empty-text="目前沒有待審核的申請"
        />
    </AdminLayout>
</template>

<script setup lang="ts">
import { BookingWorkspace } from '@/components/admin/workspace';
import { WORKSPACE_STATUS_TABS } from '@/constants/bookingWorkspace';
import { AdminLayout } from '@/layouts';
import type {
    AdminBookingItem,
    BookingWorkspaceFilters,
    BuildingOption,
    PaginatedData,
    Period,
} from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{
    bookings: PaginatedData<AdminBookingItem>;
    filters: BookingWorkspaceFilters;
    buildings: BuildingOption[];
    periods: Period[];
}>();
</script>
