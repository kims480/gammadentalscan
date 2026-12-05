<template>
    <div class="main-content">
        <v-card>
            <v-card-title>
                Doctors list
                <!-- {{$reverseText('pageTitle')}} -->
                <v-spacer></v-spacer>
                <AddDoctor v-if="canManage" @created="loadDoctors" />
                <v-text-field
                    v-model="search"
                    append-icon="mdi-magnify"
                    label="Search"
                    single-line
                    hide-details
                ></v-text-field>
            </v-card-title>
            <v-data-table
                dense
                v-model="selected"
                item-key="id"
                show-select
                :single-select="singleSelect"
                :headers="headers"
                :items="desserts"
                class="elevation-1"
                :search="search"
                :loading="loading"
                loading-text="Loading Users... Please wait"
            >
                <template v-slot:item.name="{ item }">
                    <!--<nuxt-link
            :to="{
              path: '/admin/users/' + item.name + '?',
              params: { id: item.id, name: item.name }
            }"
            >{{ item.name }}</nuxt-link
          >-->
                    <router-link
                        :to="{
                            name: 'admin-doctors-name',
                            params: {
                                id: item.id,
                                name: item.name,
                                doctor: item
                            }
                        }"
                        >{{ item.name }}</router-link
                    >
                    <!-- ,
                query:{doctor: item }-->
                </template>
                <template v-slot:item.active="{ item }">
                    <v-chip small :color="getActive(item.active)">{{
                        item.active == 1 ? "Active" : "inactive"
                    }}</v-chip>
                </template>

                <template class="name-ar" v-slot:item.arabic="{ item }">
                    {{ item.name_ar }}
                </template>
                <template v-slot:item.created="{ item }">
                    {{ formatDate(item.created_at) }}
                </template>

                <template v-slot:item.action="{ item }">
                    <div class="action">
                        <template v-if="canManage">
                            <Edit :user="item" @updated="loadDoctors" />
                            <v-icon
                                class="mr-2"
                                color="error"
                                title="Delete doctor"
                                aria-label="Delete doctor"
                                @click="delUser(item)"
                            >
                                mdi-account-remove
                            </v-icon>
                        </template>
                    </div>
                </template>
            </v-data-table>
        </v-card>
    </div>
</template>

<script>
import breadcumb from "@/components/breadcumb";
import Edit from "./edit";
import AddDoctor from "./add";
import DoctorServices from "@/services/DoctorServices";
// import { mapActions } from "vuex";
export default {
    components: {
        breadcumb,
        Edit,
        AddDoctor
    },

    data: () => ({
        dialog: false,
        singleSelect: true,
        selected: [],
        search: "",
        loading: true,
        pageTitle:'Doctors List',
        headers: [
            {
                text: "Doctor Name",
                align: "start",
                sortable: true,
                //  filterable: false, if we want to disable search
                value: "name",
                color: "primary"
            },
            { text: "Arabic Name", value: "name_ar", width: "15%" },
            { text: "Active", value: "active" },
            { text: "Created At", value: "created" },

            { text: "points", value: "points" },
            { text: "Action", value: "action", width: "15%", sortable: false }
        ],
        desserts: []
    }),

    head() {
        return {
            title: "Doctors List"
        };
    },
    methods: {
        getActive(isActive) {
            if (isActive == 1) return "green";
            //"green !important";
            //"background: #4caf50;";
            else return "red";
        },
        fetchUsers(date) {
            this.desserts = date;
        },
        editUser(user) {
            this.$swal.fire("edit : " + user.id + " // " + user.name);
            console.dir(this.selected);
        },
        formatDate(value) {
            if (!value) return "";
            const d = new Date(value);
            return isNaN(d.getTime()) ? "" : d.toDateString();
        },
        loadDoctors() {
            this.loading = true;
            return this.$store
                .dispatch("doctor/getDoctors")
                .then(res => {
                    this.fetchUsers(res.data.doctors);
                    this.loading = false;
                })
                .catch(err => {
                    this.loading = false;
                    console.log(err);
                });
        },
        delUser(user) {
            this.$swal
                .fire({
                    title: "Delete doctor?",
                    text: user.name + " will be deactivated and removed from the list.",
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonColor: "#d33",
                    confirmButtonText: "Yes, delete"
                })
                .then(result => {
                    if (!result.isConfirmed && !result.value) return;
                    DoctorServices.deleteDoctor(user.id)
                        .then(() => {
                            this.desserts = this.desserts.filter(
                                d => d.id !== user.id
                            );
                            this.$toasted
                                .success("Doctor deleted", {
                                    position: "top-center"
                                })
                                .goAway(3000);
                        })
                        .catch(err => {
                            const m =
                                err.response && err.response.status === 403
                                    ? "You are not authorized to delete doctors"
                                    : "Could not delete the doctor";
                            this.$swal.fire("Error", m, "error");
                        });
                });
        },
        goUser(user) {
            //this.$router.push("/admin/users/" + user.id);
        }
    },
    created() {
        // this.$toast.show("Loading table in...");
        this.$store
            .dispatch("doctor/getDoctors")
            .then(res => {
                this.fetchUsers(res.data.doctors);
                this.loading = false;
                this.$toasted
                    .success("users table loaded", {
                        position: "top-center",
                        className: "mytoast",
                        type: "success",
                        icon: {
                            name: "check",
                            after: true
                        }
                    })
                    .goAway(3000);
            })
            .catch(err => {
                console.log(err);
            });
    },
    computed: {
        canManage() {
            return this.$store.getters["checkPermission"]([
                "SUPER_ADMIN",
                "DEVELOPER"
            ]);
        }
    }
};
</script>

<style lang="scss" scoped>
.action {
    display: flex;
    align-items: center;
}
.username {
    color: rgb(73, 32, 255);
}
.name_ar {
    color: rgb(73, 32, 255);
}
.username:hover {
    color: rgb(2, 185, 84);
    cursor: pointer;
}
</style>
